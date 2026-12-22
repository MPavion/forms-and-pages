<?php

namespace App\Services\Forms;

use App\Models\Entry;
use App\Support\PublicUrl;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Tells another system (Leads, n8n...) when someone finishes, or abandons, a form.
 * The body is JSON and signed exactly as Leads signed it, so existing receivers keep working:
 * X-Forms-Signature is "sha256=" + HMAC-SHA256 of the body with the form's secret.
 */
class FormWebhook
{
    public const EVENTS = ['form.completed', 'form.awaiting_documents', 'form.documents_received', 'form.abandoned'];

    /** @return array<string, mixed> */
    public static function payload(Entry $entry, string $event): array
    {
        $form = $entry->form;
        $fields = collect($entry->fields());

        return [
            'event' => $event,
            'sent_at' => now()->toIso8601String(),
            'form' => ['slug' => $form->slug, 'headline' => $form->headline, 'version' => $entry->version?->number],
            'submission' => [
                'id' => $entry->id, 'status' => $entry->status, 'external_ref' => $entry->external_ref, 'email' => $entry->email,
                'opened_at' => $entry->opened_at?->toIso8601String(), 'completed_at' => $entry->completed_at?->toIso8601String(),
                'abandoned_at' => $entry->abandoned_at?->toIso8601String(), 'step_reached' => $entry->page_reached,
                'link' => $entry->url(),
            ],
            'answers' => (object) collect($entry->answers ?? [])->except($fields->where('type', 'file')->pluck('key')->all())->all(),
            'labels' => (object) $fields->whereNotIn('type', FormSchema::DISPLAY_TYPES)->mapWithKeys(fn ($f) => [$f['key'] => $f['label']])->all(),
            'files' => $entry->files()->whereNull('deleted_at')->get()->map(fn ($f) => ['id' => $f->id, 'field' => $f->field, 'name' => $f->name, 'size' => $f->size])->all(),
            'missing_documents' => app(FormDesk::class)->missingDocuments($entry),
            'results' => $entry->hasResults() ? ['totals' => (object) ($entry->scores['totals'] ?? []), 'results' => collect($entry->scores['results'])
                ->map(fn ($r) => ['total' => $r['total'], 'score' => $r['score'], 'max' => $r['max'], 'title' => $r['title']])->all()] : null,
            'consent' => array_filter(['text' => $entry->meta['consent_text'] ?? null, 'at' => $entry->meta['consent_at'] ?? null]) ?: null,
            'source' => (object) collect($entry->meta ?? [])->except(['consent_text', 'consent_at', 'notifuse_at', 'notifuse_error'])->all(),
        ];
    }

    public static function signature(string $body, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $body, $secret);
    }

    /** Sends one event. Throws when the address is not allowed or the other side does not answer 2xx, so the job can retry. */
    public function send(Entry $entry, string $event): void
    {
        $form = $entry->form;
        $url = trim((string) $form->webhook_url);
        if ($url === '' || $form->private_answers) {
            return;
        }
        PublicUrl::assert($url);
        $body = json_encode(self::payload($entry, $event), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $response = Http::timeout(15)->withOptions(['allow_redirects' => false])
            ->withHeaders(['X-Forms-Event' => $event, 'X-Forms-Signature' => self::signature($body, $form->signingSecret()), 'User-Agent' => 'FormsAndPages-Webhook/1.0'])
            ->withBody($body, 'application/json')->post($url);
        if (! $response->successful()) {
            throw new RuntimeException('The webhook answered '.$response->status().'.');
        }
    }
}
