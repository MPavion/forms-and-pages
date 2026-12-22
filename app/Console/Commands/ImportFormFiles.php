<?php

namespace App\Console\Commands;

use App\Models\Form;
use App\Models\Site;
use App\Models\Workspace;
use App\Services\Forms\FormSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Loads forms written as files (for example the copies of Martin's Fluent Forms and Gravity Forms in
 * database/imports/wordpress) as unpublished drafts, so they can be checked in the builder before anyone sees them.
 * A file is {name, slug, website, category? (a key of Form::CATEGORIES), headline?, intro?, thank_you?, redirect_url?, button_texts?, delete_files_after_days?, steps, scoring?, source: {plugin, id, page}}. Each file is a
 * whole form of its own, not a template (Martin, 2026-12-18: templates are made from finished forms later).
 * Forms whose address is already taken are left alone, so it is safe to run again. With --refresh, a form that was
 * loaded from the same file and has not been edited or published since is brought up to date with the file.
 */
class ImportFormFiles extends Command
{
    protected $signature = 'forms:import-files
        {paths?* : JSON files to load (default: every file in database/imports/wordpress)}
        {--dry-run : Only report what would be made and what our format cannot hold}
        {--refresh : Update drafts loaded earlier from these files, if nobody has edited or published them since}';

    protected $description = 'Load forms from JSON files as unpublished drafts';

    public function handle(): int
    {
        $paths = $this->argument('paths') ?: glob(database_path('imports/wordpress/*.json'));
        $workspace = Workspace::main();
        $failed = false;

        foreach ($paths as $path) {
            $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            $label = basename($path);
            if (! is_array($data) || blank($data['slug'] ?? null)) {
                $this->error("{$label}: not a form file.");
                $failed = true;

                continue;
            }
            $slug = Str::slug($data['slug']);
            $existing = Form::where('slug', $slug)->first();
            if ($existing && ! ($this->option('refresh') && $this->untouched($existing, $data))) {
                $this->line("{$slug}: already here, left alone.");

                continue;
            }
            $site = $this->site($workspace, (string) ($data['website'] ?? ''));
            if (! $site) {
                $this->warn("{$slug}: no website called \"".($data['website'] ?? '').'" under Admin > Websites, skipped.');
                $failed = true;

                continue;
            }

            $steps = is_array($data['steps'] ?? null) ? $data['steps'] : [];
            $scoring = is_array($data['scoring'] ?? null) ? $data['scoring'] : null;
            $clean = FormSchema::clean($steps);
            foreach ($this->lost($steps, $clean) as $problem) {
                $this->warn("{$slug}: {$problem}");
            }
            if ($this->option('dry-run')) {
                $this->info("{$slug}: would be ".($existing ? 'refreshed' : 'made')." under {$site->name} with ".count($clean).' step(s).');

                continue;
            }
            $buttons = $this->buttons($data);
            if ($existing) {
                $existing->forceFill([
                    'headline' => (string) ($data['headline'] ?? $data['name'] ?? $slug), 'intro' => $data['intro'] ?? null, 'thank_you' => $data['thank_you'] ?? null,
                    'steps' => $clean, 'scoring' => $scoring, 'button_texts' => $buttons, 'redirect_url' => $this->redirect($data),
                ])->save();
                // Keep it looking untouched, so a later refresh can update it again.
                $existing->forceFill(['created_at' => $existing->updated_at])->saveQuietly();
                $this->info("{$slug}: refreshed from the file (".count($clean).' step(s)).');

                continue;
            }
            Form::create(array_filter([
                'workspace_id' => $workspace->id, 'site_id' => $site->id, 'name' => Str::limit((string) ($data['name'] ?? $slug), 120, ''), 'slug' => $slug,
                'headline' => (string) ($data['headline'] ?? $data['name'] ?? $slug), 'intro' => $data['intro'] ?? null, 'thank_you' => $data['thank_you'] ?? null, 'steps' => $clean, 'scoring' => $scoring,
                'imported_from' => $this->source($data), 'button_texts' => $buttons, 'redirect_url' => $this->redirect($data),
                'delete_files_after_days' => is_numeric($data['delete_files_after_days'] ?? null) ? max(1, min(3650, (int) $data['delete_files_after_days'])) : null,
                'category' => isset(Form::CATEGORIES[$data['category'] ?? '']) ? $data['category'] : null,
            ], fn ($v) => $v !== null));
            $this->info("{$slug}: made as a draft under {$site->name} (".count($clean).' step(s)). Check it in the builder, then publish.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** Loaded from this same file, never published, and not changed since it was loaded. */
    private function untouched(Form $form, array $data): bool
    {
        return $form->imported_from !== null && $form->imported_from === $this->source($data) && ! $form->published_version_id
            && $form->updated_at && $form->created_at && $form->updated_at->diffInSeconds($form->created_at, true) < 5;
    }

    /** The wording of the Submit, Next and Back buttons (older files have submit_text only). */
    private function buttons(array $data): ?array
    {
        $b = is_array($data['button_texts'] ?? null) ? $data['button_texts'] : [];
        if (! isset($b['submit']) && filled($data['submit_text'] ?? null)) {
            $b['submit'] = $data['submit_text'];
        }
        $b = array_filter(array_intersect_key($b, array_flip(['submit', 'next', 'back'])), fn ($v) => is_string($v) && trim($v) !== '');

        return $b ?: null;
    }

    /** The page people are sent to when they finish, if the file names one (https only). */
    private function redirect(array $data): ?string
    {
        $url = trim((string) ($data['redirect_url'] ?? ''));

        return str_starts_with($url, 'https://') && strlen($url) <= 250 && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    /** The website by name, or by one of its domains. */
    private function site(Workspace $workspace, string $website): ?Site
    {
        $website = trim(Str::lower($website));
        if ($website === '') {
            return null;
        }

        return Site::where('workspace_id', $workspace->id)->get()->first(fn (Site $s) => Str::lower($s->name) === $website
            || in_array($website, array_map(fn ($d) => Str::lower(trim($d)), preg_split('/\s+/', (string) $s->domains) ?: []), true));
    }

    /** e.g. fluentforms:7, kept so we can tell where a form came from. */
    private function source(array $data): ?string
    {
        $plugin = Str::lower(preg_replace('/\W/', '', (string) ($data['source']['plugin'] ?? '')));

        return $plugin !== '' ? Str::limit($plugin.':'.($data['source']['id'] ?? ''), 40, '') : null;
    }

    /** Questions or show-only-if rules that FormSchema::clean() had to drop: each one is a gap in our format. */
    private function lost(array $steps, array $clean): array
    {
        $kept = [];
        foreach ($clean as $step) {
            foreach ($step['fields'] as $f) {
                $kept[$f['key']] = $f;
            }
        }
        $out = [];
        foreach ($steps as $step) {
            foreach ((array) ($step['fields'] ?? []) as $f) {
                $key = FormSchema::key($f['key'] ?? '');
                if (! isset($kept[$key])) {
                    $out[] = 'question "'.Str::limit((string) ($f['label'] ?? $key), 50).'" ('.($f['type'] ?? '?').') could not be kept.';
                } elseif (isset($f['visible_if']) && ! isset($kept[$key]['visible_if'])) {
                    $out[] = 'the show-only-if rule on "'.Str::limit((string) ($f['label'] ?? $key), 50).'" could not be kept.';
                }
            }
        }

        return $out;
    }
}
