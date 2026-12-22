<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\EntryFile;
use App\Models\Form;
use App\Models\InviteCode;
use App\Models\Workspace;
use App\Services\Forms\FormDesk;
use App\Services\Forms\FormWebhook;
use App\Support\WorkingDays;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * For other systems (Martin's Leads): make a private, pre-filled link for someone they already know,
 * check an entry, and fetch an uploaded document. Authenticated with the workspace key (Bearer).
 */
class LinkController extends Controller
{
    public function __construct(private readonly FormDesk $desk) {}

    public function link(Request $request, string $slug): JsonResponse
    {
        $form = $this->form($request, $slug);
        $data = $request->validate([
            'external_ref' => ['required', 'string', 'max:100'],
            'prefill' => ['nullable', 'array', 'max:40'],
        ]);
        $prefill = array_map(fn ($v) => is_string($v) ? mb_substr($v, 0, 500) : $v, array_filter($data['prefill'] ?? [], fn ($v) => is_scalar($v)));
        $entry = $this->desk->linkFor($form, $data['external_ref'], $prefill);

        return response()->json($this->summary($entry->setRelation('form', $form)), $entry->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * A personal invitation code for an order form, for Martin's Leads to put in its emails (Martin, 2026-12-21).
     * One code per external_ref: asking again returns the same code, so a retried request never makes a second one.
     */
    public function inviteCode(Request $request, string $slug): JsonResponse
    {
        $form = $this->form($request, $slug);
        abort_unless(collect($form->publishedVersion?->steps ?? [])->flatMap(fn ($s) => $s['fields'] ?? [])->contains('type', 'invite_code'),
            422, 'This form does not take invitation codes.');
        $data = $request->validate([
            'external_ref' => ['required', 'string', 'max:100'],
            'label' => ['nullable', 'string', 'max:120'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:730'],
            'expires_at' => ['nullable', 'date', 'after:now', 'before:+2 years'],
        ]);
        // Without either, a code lasts 3 working days (Martin, 2026-12-21).
        $expires = isset($data['expires_at']) ? Carbon::parse($data['expires_at'])
            : (isset($data['expires_in_days']) ? now()->addDays($data['expires_in_days'])->endOfDay() : WorkingDays::endAfter(now(), InviteCode::DEFAULT_WORKING_DAYS));

        $code = InviteCode::where('workspace_id', $form->workspace_id)->where('form_id', $form->id)
            ->where('external_ref', $data['external_ref'])->first();
        $made = false;
        if (! $code) {
            $code = InviteCode::make($form->workspace_id, $data['label'] ?? 'Leads: '.$data['external_ref'], null, $data['max_uses'] ?? 1, $form->id, $expires);
            $code->update(['external_ref' => $data['external_ref']]);
            $code->refresh(); // picks up the defaults the database filled in (active, uses)
            $made = true;
        } elseif ($code->expires_at && $code->expires_at->isPast() && $code->uses === 0 && $expires->isFuture()) {
            $code->update(['expires_at' => $expires]); // asked again after it ran out, unused: the same code gets a new end date
        }

        return response()->json([
            'code' => $code->code,
            'external_ref' => $code->external_ref,
            'url' => route('forms.start', $form->slug).'?code='.rawurlencode($code->code),
            'usable' => $code->canBeUsedOn($form),
            'uses' => $code->uses,
            'max_uses' => $code->max_uses,
            'expires_at' => $code->expires_at?->toIso8601String(),
        ], $made ? 201 : 200);
    }

    public function entry(Request $request, int $id): JsonResponse
    {
        $entry = $this->entryFor($request, $id);

        abort_if($entry->form->private_answers, 403, 'This form is private. Its answers can only be read in the admin.');

        // The same shape as the webhook, so a receiver can check a webhook by fetching the entry itself.
        return response()->json($this->summary($entry) + FormWebhook::payload($entry, 'entry'));
    }

    public function file(Request $request, int $id, int $file)
    {
        $entry = $this->entryFor($request, $id);
        abort_if($entry->form->private_answers, 403, 'This form is private. Its documents can only be opened in the admin.');
        $f = EntryFile::where('entry_id', $entry->id)->whereNull('deleted_at')->findOrFail($file);
        abort_unless(Storage::disk('local')->exists($f->path), 404);

        return Storage::disk('local')->download($f->path, $f->name);
    }

    private function workspace(Request $request): Workspace
    {
        $ws = Workspace::forApiKey($request->bearerToken());
        abort_unless($ws, 401, 'A valid API key is needed.');

        return $ws;
    }

    private function form(Request $request, string $slug): Form
    {
        $form = Form::where('workspace_id', $this->workspace($request)->id)->where('slug', $slug)->firstOrFail();
        abort_unless($form->active && $form->isPublished(), 409, 'This form is not live.');

        return $form;
    }

    private function entryFor(Request $request, int $id): Entry
    {
        $ws = $this->workspace($request);

        return Entry::with('form', 'version')->whereHas('form', fn ($q) => $q->where('workspace_id', $ws->id))->findOrFail($id);
    }

    private function summary(Entry $entry): array
    {
        return ['id' => $entry->id, 'url' => $entry->url(), 'upload_url' => $entry->uploadUrl(), 'status' => $entry->status,
            'external_ref' => $entry->external_ref, 'step_reached' => $entry->page_reached, 'completed_at' => $entry->completed_at?->toIso8601String()];
    }
}
