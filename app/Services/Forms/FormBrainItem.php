<?php

namespace App\Services\Forms;

use App\Filament\Resources\Forms\FormResource;
use App\Models\Form;
use App\Services\Reports\BrainClient;
use Illuminate\Support\Str;

/**
 * One item per published form in Martin's brain (Martin 2026-12-18: "This is where we will be storing all the form
 * details"), so the brain and every AI connected to it can find forms by searching. It describes the form: what it is
 * for, its website, questions, results, links and marking criteria. It never holds anyone's answers.
 */
class FormBrainItem
{
    public function __construct(private readonly BrainClient $brain) {}

    public function sync(Form $form): int
    {
        $form->loadMissing('site', 'sites', 'publishedVersion', 'reportGuide');
        $id = $this->brain->save($form->brain_item_id, [
            'title' => self::title($form), 'body_md' => self::body($form),
            'type' => 'reference', 'area' => 'webdesign', 'space' => 'business',
            'tags' => array_values(array_filter(['form', 'forms-and-pages', $form->category, $form->site?->slug])),
            'source_name' => 'Forms and Pages', 'source_url' => $form->publicUrl(),
        ]);
        $form->forceFill(['brain_item_id' => $id, 'brain_synced_at' => now(), 'brain_error' => null])->saveQuietly();

        return $id;
    }

    public static function title(Form $form): string
    {
        return Str::limit('Form: '.$form->name.($form->site ? ' ('.$form->site->name.')' : ''), 190, '');
    }

    public static function body(Form $form): string
    {
        $v = $form->publishedVersion;
        $steps = $v?->steps ?? $form->steps ?? [];
        $out = ['# '.($form->headline ?: $form->name), ''];
        if (filled($form->intro)) {
            $out[] = Str::limit(trim(strip_tags((string) $form->intro)), 600);
            $out[] = '';
        }
        $out[] = '## At a glance';
        $out[] = '- Type: '.Str::before(Form::CATEGORIES[$form->category] ?? 'Other', ' (');
        $out[] = '- Websites: '.($form->allSites()->pluck('name')->implode(', ') ?: 'none set');
        $out[] = '- Live version: '.($v ? $v->number.', published '.$v->created_at?->format('j M Y') : 'not published');
        if ($form->made_by_ai) {
            $out[] = '- First drafted by AI ('.$form->made_by_ai.') through the brain';
        }
        $out[] = '- Slug: `'.$form->slug.'` (use with the MCP tools form-get, form-entries)';
        $out[] = '- Link: '.$form->publicUrl();
        $out[] = '- Admin: '.FormResource::getUrl('build', ['record' => $form], panel: 'admin');
        $out[] = '';
        $out[] = '## Questions';
        foreach (array_values($steps) as $i => $step) {
            $out[] = '### Step '.($i + 1).(filled($step['title'] ?? null) ? ': '.$step['title'] : '');
            foreach ($step['fields'] ?? [] as $f) {
                if (($f['type'] ?? '') === 'info') {
                    continue;
                }
                $opts = collect($f['options'] ?? [])->map(fn ($o) => ($o['label'] ?? $o['value'] ?? '').(isset($o['score']) ? ' ('.$o['score'].')' : ''))->filter()->implode('; ');
                $out[] = '- '.Str::limit((string) ($f['label'] ?? $f['key']), 200).' ['.(FormSchema::TYPES[$f['type']] ?? $f['type']).(! empty($f['required']) ? ', required' : '').']'
                    .($opts !== '' ? ': '.Str::limit($opts, 400) : '');
            }
        }
        $scoring = $v?->scoring ?: $form->scoring;
        if ($scoring) {
            $out[] = '';
            $out[] = '## Results';
            foreach ($scoring['results'] ?? [] as $r) {
                $range = isset($r['min']) || isset($r['max']) ? ' ('.($r['total'] ?? 'total').' '.($r['min'] ?? '…').' to '.($r['max'] ?? '…').')' : '';
                $out[] = '- **'.$r['title'].'**'.$range.': '.Str::limit(trim((string) ($r['text'] ?? '')), 300);
            }
        }
        $criteria = $form->reportGuide?->brain_items ?? [];
        $out[] = '';
        $out[] = '## AI report';
        $out[] = $criteria ? 'Marking criteria: '.collect($criteria)->map(fn ($id) => '#'.$id)->implode(', ').'. Reports are '.($form->reportGuide?->active ? 'on' : 'off').'.'
            : 'No marking criteria linked.';
        $out[] = '';
        $out[] = '_Kept up to date by Forms and Pages each time the form is published. Responses stay in Forms and Pages: read them with form-entries._';

        return implode("\n", $out);
    }
}
