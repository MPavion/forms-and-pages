<?php

namespace App\Jobs;

use App\Models\Entry;
use App\Services\Forms\FormSchema;
use App\Services\Orders\LeadsClient;
use App\Services\Orders\OrderDesk;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends a finished order to Martin's Leads: the report order once, then any Contract Check documents not sent yet
 * (now, or when they upload them later). Safe to run again: it remembers what it sent in the entry's meta.
 */
class SendOrderToLeads implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $entryId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    public function handle(LeadsClient $leads): void
    {
        $entry = Entry::with('form', 'version')->find($this->entryId);
        $order = $entry?->meta['order'] ?? null;
        if (! $entry || $entry->form->private_answers || ! $entry->isDone() || ! $order || ! in_array($order['status'] ?? null, ['paid', 'free', 'manual'], true)) {
            return;
        }
        try {
            if (! ($entry->meta['leads_report_id'] ?? null)) {
                $answer = $leads->requestReport(self::payload($entry, $order));
                $this->remember($entry, ['leads_report_id' => (int) $answer['id']]);
            }
            $sent = (array) ($entry->meta['leads_files_sent'] ?? []);
            $files = $entry->files()->whereNull('deleted_at')->whereNotIn('id', $sent ?: [0])->orderBy('id')->get()
                ->filter(fn ($f) => in_array($f->field, self::documentFields($entry), true))->take(5);
            if ($files->isNotEmpty()) {
                $leads->sendDocuments((int) $entry->meta['leads_report_id'], $files->map(fn ($f) => ['path' => $f->path, 'name' => $f->name])->all());
                $this->remember($entry, ['leads_files_sent' => array_values(array_merge($sent, $files->pluck('id')->all()))]);
            }
            $this->remember($entry, ['leads_error' => null]);
        } catch (Throwable $e) {
            $this->remember($entry, ['leads_error' => Str::limit($e->getMessage(), 240)]);
            throw $e;
        }
    }

    /** What Leads needs to make the report: the business, who asked, and what they ordered. */
    public static function payload(Entry $entry, array $order): array
    {
        $answers = $entry->answers ?? [];
        $fields = collect($entry->fields());
        $value = fn (string $prefill) => ($f = $fields->firstWhere('prefill', $prefill)) ? trim((string) ($answers[$f['key']] ?? '')) : '';
        $mobile = ($f = $fields->firstWhere('type', 'uk_mobile')) ? FormSchema::normaliseMobile((string) ($answers[$f['key']] ?? '')) : null;
        $b = (array) ($order['business'] ?? []);

        return array_filter([
            'type' => $order['report_type'] ?? null,
            'company_number' => $b['company_number'] ?? null,
            'company_name' => $b['name'] ?? null,
            'postcode' => $b['postcode'] ?? null,
            'address' => $b['address'] ?? null,
            'name' => trim($value('first_name').' '.$value('last_name')) ?: null,
            'email' => $entry->email,
            'phone' => $mobile,
            'external_ref' => 'fap:'.$entry->id,
            'opt_in' => in_array('yes', (array) ($answers['opt_in'] ?? []), true) ?: null, // they ticked the box for the explainer emails
            'order' => [
                'items' => array_column($order['items'], 'value'),
                'paid_pence' => (int) ($order['paid_pence'] ?? 0),
                'way' => $order['way'],
                'code' => $order['code_label'] ?? null,
                'invite_ref' => $order['code_ref'] ?? null, // the Leads reference of the code, so Leads knows which business it emailed
                'manual_check' => $order['way'] === 'manual',
            ],
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** The file questions whose documents are for the Contract Check (every file question on an order form). */
    private static function documentFields(Entry $entry): array
    {
        return collect($entry->fields())->where('type', 'file')->pluck('key')->all();
    }

    private function remember(Entry $entry, array $values): void
    {
        $entry->refresh();
        $entry->update(['meta' => array_merge($entry->meta ?? [], $values)]);
    }
}
