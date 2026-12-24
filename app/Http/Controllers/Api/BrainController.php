<?php

namespace App\Http\Controllers\Api;

use App\Filament\Resources\Forms\FormResource;
use App\Http\Controllers\Controller;
use App\Jobs\SyncFormToBrain;
use App\Models\Entry;
use App\Models\Form;
use App\Models\ReportGuide;
use App\Models\Site;
use App\Models\Workspace;
use App\Services\Forms\FormBuilder;
use App\Services\Forms\FormSchema;
use App\Services\Forms\FormScoring;
use App\Services\Forms\FormWebhook;
use App\Services\Reports\BrainClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * For Martin's brain (brain.pavion.net), which passes these on to any AI connected to it (Martin, 2026-12-18).
 * Authenticated with the brain key (Admin > Settings), not the Leads key. The brain can read forms and every
 * response, and make or change DRAFTS. Nothing here publishes, deletes or changes an answer: Martin publishes
 * in the admin.
 *
 * Private forms (Martin, 2026-12-22) are the exception: an AI sees their questions and how many entries there are,
 * never who filled them in or what they said.
 */
class BrainController extends Controller
{
    /** The form format, so any AI writes valid steps. */
    public function format(Request $request): JsonResponse
    {
        $ws = $this->workspace($request);

        return response()->json([
            'types' => FormSchema::TYPES,
            'choice_types' => FormSchema::CHOICE_TYPES,
            'limits' => ['steps' => FormSchema::MAX_STEPS, 'questions_per_step' => FormSchema::MAX_FIELDS_PER_STEP, 'options' => FormSchema::MAX_OPTIONS],
            'categories' => Form::CATEGORIES,
            'sites' => Site::where('workspace_id', $ws->id)->orderBy('name')->get()->map(fn (Site $s) => ['slug' => $s->slug, 'name' => $s->name])->all(),
            'field' => '{key, type, label, help?, required?, options?: [{value, label, score?, scores?}], rows? (grid), min?, max?, step?, '
                .'min_label?, max_label?, scored?, score_group?, visible_if?: {field, equals|not_equals|contains|at_least|at_most} or {all|any: [...]}, '
                .'width?: full|half|third, columns?: 1-4 and columns_phone?: 1-2 (checkbox, radio)}',
            'step' => '{title?, intro?, fields: [field, ...]}',
            'scoring' => '{totals?: [{key, label}], results: [{section?, total?, min?, max?, when?, highest?, always?, title, text, hide_score?}], show_score, email}',
        ]);
    }

    /** Forms, newest first. Filters: site (slug), q (name), category. */
    public function forms(Request $request): JsonResponse
    {
        $ws = $this->workspace($request);
        $q = Form::where('workspace_id', $ws->id)->with('site', 'publishedVersion')
            ->withCount(['entries', 'entries as started_count' => fn (Builder $e) => $e->whereNotIn('status', ['sent', 'opened']), 'entries as completed_count' => fn (Builder $e) => $e->whereIn('status', ['completed', 'awaiting_documents'])]);
        if ($slug = $request->query('site')) {
            $site = Site::where('workspace_id', $ws->id)->where('slug', $slug)->first();
            $q->onSite($site?->id ?? 0);
        }
        if ($text = trim((string) $request->query('q'))) {
            $q->where(fn (Builder $w) => $w->where('name', 'like', '%'.$text.'%')->orWhere('headline', 'like', '%'.$text.'%'));
        }
        if ($cat = $request->query('category')) {
            $q->where('category', $cat);
        }

        return response()->json(['forms' => $q->orderByDesc('id')->limit(200)->get()->map(fn (Form $f) => $this->card($f))->all()]);
    }

    /** One form: the draft being edited, and whether the live copy differs. */
    public function form(Request $request, string $slug): JsonResponse
    {
        $form = $this->formFor($request, $slug)->load('site', 'sites', 'publishedVersion', 'reportGuide');

        return response()->json($this->card($form) + [
            'intro' => $form->intro, 'thank_you' => $form->thank_you,
            'steps' => $form->steps, 'scoring' => $form->scoring,
            'live_version' => $form->publishedVersion?->number,
            'other_sites' => $form->sites->pluck('slug')->all(),
            'criteria' => $form->reportGuide?->brain_items ?? [],
            'report_on' => (bool) $form->reportGuide?->active,
        ]);
    }

    /** Makes a new draft form. Never published here. */
    public function create(Request $request): JsonResponse
    {
        $ws = $this->workspace($request);
        $data = $this->validated($request, true);
        $problems = FormBuilder::problems($data['steps']);
        if ($problems) {
            return response()->json(['message' => 'The form was not saved.', 'problems' => $problems], 422);
        }
        $site = $this->site($ws, $data['site'] ?? null);
        $form = Form::create([
            'workspace_id' => $ws->id, 'site_id' => $site?->id, 'name' => $data['name'],
            'headline' => $data['headline'] ?? $data['name'], 'intro' => $data['intro'] ?? null, 'thank_you' => $data['thank_you'] ?? null,
            'steps' => FormSchema::clean($data['steps']), 'scoring' => FormScoring::clean($data['scoring'] ?? null),
            'category' => $data['category'] ?? 'other', 'made_by_ai' => $this->client($request),
        ]);
        Log::info('Brain made a draft form', ['form' => $form->id, 'ai' => $this->client($request)]);

        return response()->json($this->card($form->refresh()->load('site')) + ['steps' => $form->steps], 201);
    }

    /** Changes a form's DRAFT. The live copy people answer stays until Martin publishes. */
    public function update(Request $request, string $slug): JsonResponse
    {
        $form = $this->formFor($request, $slug);
        $data = $this->validated($request, false);
        $warnings = [];
        if (array_key_exists('steps', $data)) {
            $problems = FormBuilder::problems($data['steps']);
            if ($problems) {
                return response()->json(['message' => 'The draft was not saved.', 'problems' => $problems], 422);
            }
            $data['steps'] = FormSchema::clean($data['steps']);
            $keys = collect($data['steps'])->flatMap(fn ($s) => $s['fields'] ?? [])->pluck('key')->all();
            $gone = array_values(array_diff(FormBuilder::lockedKeys($form), $keys));
            if ($gone) {
                $warnings[] = 'These questions are in the live form but not in the draft, so earlier answers to them will not show against the new version: '
                    .implode(', ', $gone).'. Keep their keys if they are the same question reworded.';
            }
        }
        if (array_key_exists('scoring', $data)) {
            $data['scoring'] = FormScoring::clean($data['scoring']);
        }
        if (array_key_exists('site', $data)) {
            $data['site_id'] = $this->site($form->workspace, $data['site'])?->id ?? $form->site_id;
        }
        $form->update(collect($data)->only(['name', 'headline', 'intro', 'thank_you', 'steps', 'scoring', 'category', 'site_id'])->all());
        Log::info('Brain changed a draft form', ['form' => $form->id, 'ai' => $this->client($request)]);

        return response()->json($this->card($form->refresh()->load('site', 'publishedVersion')) + ['steps' => $form->steps, 'warnings' => $warnings]);
    }

    /** Which brain items are this form's marking criteria for AI reports. Switching reports on stays with Martin. */
    public function criteria(Request $request, string $slug): JsonResponse
    {
        $form = $this->formFor($request, $slug);
        $data = $request->validate(['brain_items' => ['present', 'array', 'max:20'], 'brain_items.*' => ['integer', 'min:1']]);
        $guide = $form->reportGuide ?? new ReportGuide(['form_id' => $form->id, 'active' => false]);
        $guide->form()->associate($form);
        $guide->brain_items = $data['brain_items'];
        $guide->save();
        if ($form->isPublished() && BrainClient::canWrite()) {
            SyncFormToBrain::dispatch($form->id); // the form's brain item lists its criteria
        }

        return response()->json(['slug' => $form->slug, 'criteria' => $guide->brain_items ?? [], 'report_on' => $guide->active]);
    }

    /** Responses to one form as short cards, newest first. Filters: status, since (date), q (email or name). */
    public function entries(Request $request, string $slug): JsonResponse
    {
        $form = $this->formFor($request, $slug);
        if ($form->private_answers) {
            return response()->json(['form' => $form->slug, 'private' => true, 'total' => $form->entries()->count(), 'page' => 1, 'entries' => [],
                'message' => 'This form is private. Its entries can only be read by Martin in the Forms and Pages admin.']);
        }
        $data = $request->validate(['status' => ['nullable', 'string'], 'since' => ['nullable', 'date'], 'q' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = Entry::where('form_id', $form->id);
        if ($data['status'] ?? null) {
            $data['status'] === 'done' ? $q->whereIn('status', ['completed', 'awaiting_documents']) : $q->where('status', $data['status']);
        }
        if ($data['since'] ?? null) {
            $q->where('updated_at', '>=', $data['since']);
        }
        $limit = (int) ($data['limit'] ?? 25);
        $page = (int) ($data['page'] ?? 1);
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->get();
        if ($text = Str::lower(trim((string) ($data['q'] ?? '')))) {
            $rows = $rows->filter(fn (Entry $e) => str_contains(Str::lower($e->email.' '.$this->name($e)), $text))->values();
            $total = $rows->count();
        }
        $rows = $rows->slice(($page - 1) * $limit, $limit)->values();

        return response()->json(['form' => $form->slug, 'total' => $total, 'page' => $page, 'entries' => $rows->map(fn (Entry $e) => [
            'id' => $e->id, 'status' => $e->status, 'status_label' => $e->statusLabel(), 'name' => $this->name($e), 'email' => $e->email,
            'started_at' => $e->created_at?->toIso8601String(), 'completed_at' => $e->completed_at?->toIso8601String(),
            'results' => collect($e->scores['results'] ?? [])->pluck('title')->all(),
        ])->all()]);
    }

    /** One person's full answers. Every look is noted in the log with the AI that asked. */
    public function entry(Request $request, int $id): JsonResponse
    {
        $ws = $this->workspace($request);
        $entry = Entry::with('form', 'version')->whereHas('form', fn ($q) => $q->where('workspace_id', $ws->id))->findOrFail($id);
        abort_if($entry->form->private_answers, 403, 'This form is private. Its entries can only be read by Martin in the Forms and Pages admin.');
        Log::info('Brain read an entry', ['entry' => $entry->id, 'form' => $entry->form_id, 'ai' => $this->client($request)]);

        return response()->json(['id' => $entry->id, 'name' => $this->name($entry)] + FormWebhook::payload($entry, 'entry'));
    }

    protected function card(Form $f): array
    {
        return [
            'slug' => $f->slug, 'name' => $f->name, 'headline' => $f->headline, 'category' => $f->category,
            'site' => $f->site?->slug, 'state' => ! $f->active ? 'off' : (! $f->isPublished() ? 'draft' : ($f->hasUnpublishedChanges() ? 'live, draft changes waiting' : 'live')),
            'private' => $f->private_answers, 'made_by_ai' => $f->made_by_ai, 'brain_item_id' => $f->brain_item_id, 'entries' => $f->entries_count ?? $f->entries()->count(),
            'started' => $f->started_count ?? $f->entries()->whereNotIn('status', ['sent', 'opened'])->count(), // answered something; 'entries' counts every time it was shown
            'completed' => $f->completed_count ?? $f->entries()->whereIn('status', ['completed', 'awaiting_documents'])->count(),
            'link' => $f->isPublished() ? $f->publicUrl() : null,
            'admin_url' => FormResource::getUrl('build', ['record' => $f], panel: 'admin'),
            'preview_url' => route('admin.forms.preview', $f),
            'updated_at' => $f->updated_at?->toIso8601String(),
        ];
    }

    private function validated(Request $request, bool $creating): array
    {
        $need = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$need, 'string', 'max:120'],
            'headline' => ['sometimes', 'nullable', 'string', 'max:200'],
            'intro' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'thank_you' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'steps' => [$need, 'array'],
            'scoring' => ['sometimes', 'nullable', 'array'],
            'category' => ['sometimes', 'string', 'in:'.implode(',', array_keys(Form::CATEGORIES))],
            'site' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
    }

    /** Whose key it is. PlannerController swaps this for YEUK's own key. */
    protected function workspace(Request $request): Workspace
    {
        $ws = Workspace::forBrainKey($request->bearerToken());
        abort_unless($ws, 401, 'A valid brain key is needed.');

        return $ws;
    }

    protected function formFor(Request $request, string $slug): Form
    {
        return Form::where('workspace_id', $this->workspace($request)->id)->where('slug', $slug)->firstOrFail();
    }

    private function site(Workspace $ws, ?string $slug): ?Site
    {
        if (blank($slug)) {
            return null;
        }
        $site = Site::where('workspace_id', $ws->id)->where(fn ($q) => $q->where('slug', $slug)->orWhere('name', $slug))->first();
        abort_unless($site, 422, 'No website called "'.$slug.'". See the sites in GET /api/v1/brain/format.');

        return $site;
    }

    /** Which AI asked, as the brain says (X-Brain-Client), for the "Made by AI" mark and the log. */
    protected function client(Request $request): string
    {
        return Str::limit(preg_replace('/[^\w .\-]/u', '', (string) $request->header('X-Brain-Client')) ?: 'AI', 40, '');
    }

    /** A name from the usual name questions, if they answered one. */
    private function name(Entry $e): ?string
    {
        $a = $e->answers ?? [];
        $name = trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? '')) ?: ($a['name'] ?? $a['full_name'] ?? null);

        return is_string($name) && $name !== '' ? Str::limit($name, 80, '') : null;
    }
}
