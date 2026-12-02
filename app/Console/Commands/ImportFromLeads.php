<?php

namespace App\Console\Commands;

use App\Models\Entry;
use App\Models\Form;
use App\Models\Site;
use App\Models\Workspace;
use App\Services\Forms\FormSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use Throwable;

/**
 * Copies forms, and everyone's entries, from Martin's Leads into this service. Reads Leads' database
 * read-only and never changes it. Private links keep working because each entry keeps its token.
 * Safe to run again: forms and entries already copied are left alone, new entries are added.
 */
class ImportFromLeads extends Command
{
    protected $signature = 'forms:import-leads
        {--database= : Path to Leads\' database.sqlite}
        {--files= : Path to Leads\' storage/app/private folder, to copy uploaded documents too}
        {--slug=* : Form addresses to copy (default: the two Cut My Utility Bills forms)}
        {--site= : Website name to put the forms under (made if needed)}
        {--webhook= : Send finished entries to this address (for example the Leads receiver)}';

    protected $description = 'Copy forms and their entries from Martin\'s Leads (read-only)';

    public const DEFAULT_SLUGS = ['cut-my-utility-bills-quote', 'cut-my-utility-bills-brokers'];

    public function handle(): int
    {
        $path = (string) $this->option('database');
        if (! is_file($path)) {
            $this->error('Give the path to Leads\' database.sqlite with --database.');

            return self::FAILURE;
        }
        $db = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $db->exec('PRAGMA query_only = ON');
        $workspace = Workspace::main();
        $slugs = $this->option('slug') ?: self::DEFAULT_SLUGS;

        foreach ($slugs as $slug) {
            $q = $db->prepare('SELECT * FROM landing_pages WHERE slug = ?');
            $q->execute([$slug]);
            $row = $q->fetch();
            if (! $row) {
                $this->warn("{$slug}: not found in Leads, skipped.");

                continue;
            }
            $form = $this->form($row, $workspace);
            [$added, $files] = $this->entries($db, $row, $form);
            $this->info("{$slug}: form ".($form->wasRecentlyCreated ? 'copied' : 'already here').", {$added} new entr".($added === 1 ? 'y' : 'ies').", {$files} document(s).");
        }

        return self::SUCCESS;
    }

    private function form(array $row, Workspace $workspace): Form
    {
        $existing = Form::where('slug', $row['slug'])->first();
        if ($existing) {
            return $existing;
        }
        $site = null;
        if ($name = $this->option('site')) {
            $site = Site::firstOrCreate(['workspace_id' => $workspace->id, 'name' => $name], [
                'domains' => $row['embed_sites'] ?? null, 'controller_name' => $row['controller_name'] ?? null,
                'controller_details' => $row['controller_details'] ?? null, 'privacy_email' => $row['privacy_email'] ?? null,
            ]);
        }
        $steps = FormSchema::clean(json_decode((string) $row['steps'], true));
        $form = Form::create(array_filter([
            'workspace_id' => $workspace->id, 'site_id' => $site?->id, 'name' => Str::headline($row['slug']), 'slug' => $row['slug'],
            'headline' => $row['headline'], 'intro' => $row['intro'] ?? null, 'thank_you' => $row['thank_you'] ?? null, 'steps' => $steps,
            'logo_url' => $row['logo_url'] ?? null, 'brand_colour' => $row['brand_colour'] ?? null,
            'look' => $row['look'] ?? null, 'font' => $row['font'] ?? null,
            'embed_sites' => $site ? null : ($row['embed_sites'] ?? null), 'webhook_url' => $this->option('webhook') ?: null,
            'controller_name' => $site ? null : ($row['controller_name'] ?? null), 'controller_details' => $site ? null : ($row['controller_details'] ?? null),
            'privacy_email' => $site ? null : ($row['privacy_email'] ?? null),
            'first_reminder_after_hours' => $row['first_chase_after_hours'] ?? 1, 'reminder_every_days' => $row['chase_after_days'] ?? 2,
            'max_reminders' => $row['max_chases'] ?? 2, 'delete_files_after_days' => $row['delete_files_after_days'] ?? 90,
            'active' => (bool) $row['active'], 'imported_from' => 'leads:'.$row['id'],
        ], fn ($v) => $v !== null));
        $form->publish();

        return $form;
    }

    /** @return array{0: int, 1: int} entries added, files copied */
    private function entries(PDO $db, array $row, Form $form): array
    {
        $q = $db->prepare('SELECT * FROM form_submissions WHERE landing_page_id = ? ORDER BY id');
        $q->execute([$row['id']]);
        $added = $copied = 0;
        $emailKeys = collect($form->fields())->where('type', 'email')->pluck('key');
        while ($s = $q->fetch()) {
            if (Entry::where('token', $s['token'])->exists()) {
                continue;
            }
            $answers = json_decode((string) $s['answers'], true) ?: [];
            $email = $emailKeys->map(fn ($k) => Str::lower(trim((string) ($answers[$k] ?? ''))))->first(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
            $meta = collect(json_decode((string) $s['meta'], true) ?: [])->except(['landing_page_id', 'campaign_id'])->all();
            $entry = $form->entries()->create([
                'form_version_id' => $form->published_version_id, 'token' => $s['token'],
                'external_ref' => $s['lead_id'] ? 'lead:'.$s['lead_id'] : null, 'answers' => $answers ?: null, 'meta' => $meta ?: null,
                'page_reached' => (int) $s['page_reached'], 'status' => $s['status'], 'email' => $email,
                'opened_at' => $s['opened_at'], 'started_at' => $s['started_at'], 'completed_at' => $s['completed_at'],
                'last_activity_at' => $s['updated_at'], 'reminders_sent' => (int) $s['chases_sent'], 'last_reminded_at' => $s['last_chased_at'],
                'upload_link_sent_at' => $s['upload_link_sent_at'], 'files_deleted_at' => $s['files_deleted_at'],
                // Already handled in Leads: do not send their webhook again.
                'webhook_sent_at' => $s['webhook_sent_at'] ?? $s['completed_at'],
            ]);
            $entry->forceFill(['created_at' => $s['created_at'], 'updated_at' => $s['updated_at']])->saveQuietly();
            foreach (json_decode((string) $s['files'], true) ?: [] as $f) {
                $copied += $this->file($entry, $f, (bool) $s['files_deleted_at']);
            }
            $added++;
        }

        return [$added, $copied];
    }

    private function file(Entry $entry, array $f, bool $deleted): int
    {
        $source = rtrim((string) $this->option('files'), '/').'/'.ltrim((string) ($f['path'] ?? ''), '/');
        $path = 'entries/'.$entry->id.'/'.Str::random(24).'.'.strtolower(pathinfo((string) ($f['path'] ?? ''), PATHINFO_EXTENSION) ?: 'bin');
        $ok = false;
        if (! $deleted && $this->option('files') && is_file($source)) {
            try {
                $ok = Storage::disk('local')->put($path, (string) file_get_contents($source));
            } catch (Throwable $e) {
                report($e);
            }
        }
        $entry->files()->create(['field' => (string) ($f['field'] ?? 'file'), 'path' => $path, 'name' => Str::limit((string) ($f['name'] ?? 'document'), 140, ''),
            'size' => $f['size'] ?? null, 'deleted_at' => $ok ? null : now()]);

        return $ok ? 1 : 0;
    }
}
