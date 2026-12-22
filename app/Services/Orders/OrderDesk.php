<?php

namespace App\Services\Orders;

use App\Jobs\SendOrderToLeads;
use App\Models\Entry;
use App\Models\FormEvent;
use App\Models\InviteCode;
use App\Services\Forms\FormDesk;
use App\Services\Forms\FormSchema;
use Throwable;

/**
 * Paid order forms (the Cut My Utility Bills report): a form with an `order` question. Before it finishes, the
 * order is priced on the server from the published form (never the browser), the chosen business is checked
 * again with Martin's Leads, and an invitation code is checked. Then one of three things happens:
 *  - payment: Stripe's embedded checkout opens in the form, and the form finishes once Stripe confirms the payment;
 *  - free: a valid invitation code covers the whole order;
 *  - check by hand: we found no public records for their premises, so nothing is charged and Martin checks by hand
 *    (Martin, 2026-12-21: keep their mobile number and email so we can ask them).
 * The finished order goes to Martin's Leads (SendOrderToLeads).
 */
class OrderDesk
{
    /** A business picked from Leads' matches: food hygiene id, company number or a hash. */
    public const REF = '/^(fsa|ch|x):[A-Za-z0-9]{1,40}$/';

    public function __construct(private readonly FormDesk $desk) {}

    public static function field(Entry $entry, string $type): ?array
    {
        return collect($entry->fields())->firstWhere('type', $type);
    }

    public static function isOrder(Entry $entry): bool
    {
        return self::field($entry, 'order') !== null;
    }

    /**
     * Prices the order and checks the business and code.
     *
     * @return array{0: array<string, string>, 1: ?array} errors by question, and the order
     */
    public function quote(Entry $entry, array $answers): array
    {
        $orderField = self::field($entry, 'order');
        $chosen = array_map('strval', (array) ($answers[$orderField['key']] ?? []));
        $items = [['value' => 'report', 'label' => $orderField['base']['label'], 'price_pence' => $orderField['base']['price_pence']]];
        foreach ($orderField['options'] as $o) {
            if (in_array($o['value'], $chosen, true)) {
                $items[] = $o;
            }
        }

        [$business, $error] = $this->business($entry, $answers);
        if ($error) {
            return [$error, null];
        }

        $code = null;
        if (($codeField = self::field($entry, 'invite_code')) && filled($typed = trim((string) ($answers[$codeField['key']] ?? '')))) {
            $code = InviteCode::usable($entry->form, $typed);
            if (! $code) {
                return [[$codeField['key'] => 'That code is not valid, or it has already been used. Please check it, or leave the box empty to pay.'], null];
            }
        }

        $full = array_sum(array_column($items, 'price_pence'));
        $total = $code ? 0 : $full;
        $manual = ! ($business['reportable'] ?? false);

        return [[], [
            'items' => array_map(fn ($i) => ['value' => $i['value'], 'label' => $i['label'], 'price_pence' => $i['price_pence']], $items),
            'full_pence' => $full,
            'total_pence' => $total,
            'code_id' => $code?->id,
            'code_label' => $code?->label,
            'code_ref' => $code?->external_ref, // e.g. "lead:123" for a code Martin's Leads made for one business
            'business' => $business,
            'report_type' => $orderField['report_type'] ?? null,
            // Nothing is charged when we could not find their premises: Martin checks by hand first.
            'way' => $manual ? 'manual' : ($total > 0 ? 'pay' : 'free'),
        ]];
    }

    /**
     * The business they picked, checked again with Leads, or what they typed when they chose "None of these".
     *
     * @return array{0: ?array, 1: ?array<string, string>}
     */
    private function business(Entry $entry, array $answers): array
    {
        $f = self::field($entry, 'premises');
        if (! $f) {
            return [null, null];
        }
        $name = trim((string) ($answers[$f['name_field']] ?? ''));
        $postcode = FormSchema::normalisePostcode((string) ($answers[$f['postcode_field']] ?? '')) ?? '';
        $ref = (string) ($answers[$f['key']] ?? '');
        $typed = ['ref' => null, 'name' => $name, 'postcode' => $postcode, 'address' => null, 'company_number' => null, 'reportable' => false];
        if ($ref === 'none' || $ref === '') {
            return [$typed, null];
        }
        try {
            $match = collect(app(LeadsClient::class)->premises($name, $postcode)['matches'])->firstWhere('ref', $ref);
        } catch (Throwable $e) {
            report($e);

            return [$typed + ['lookup_failed' => true], null]; // Leads is down: take the order, and Martin checks by hand
        }
        if (! $match) {
            return [null, [$f['key'] => 'Please choose your business again.']];
        }

        return [[
            'ref' => $ref, 'name' => mb_substr((string) ($match['name'] ?? $name), 0, 200), 'postcode' => $match['postcode'] ?? $postcode,
            'address' => mb_substr((string) ($match['address'] ?? ''), 0, 300) ?: null, 'company_number' => $match['company_number'] ?? null,
            'reportable' => (bool) ($match['reportable'] ?? false),
        ], null];
    }

    /** Keeps the order on the entry while they pay, and opens Stripe's checkout. */
    public function startPayment(Entry $entry, array $answers, array $order, bool $embed = false): array
    {
        $this->desk->progress($entry, $answers, (int) $entry->page_reached);
        $session = app(StripeCheckout::class)->create($entry->refresh(), $order,
            route('forms.paid', [$entry->form->slug, $entry->token]).'?session_id={CHECKOUT_SESSION_ID}'.($embed ? '&embed=1' : ''));
        $entry->update(['meta' => array_merge($entry->meta ?? [], ['order' => $order + ['status' => 'awaiting_payment', 'session' => $session['id']]])]);
        FormEvent::log($entry, 'payment');

        return ['client_secret' => $session['client_secret'], 'key' => StripeCheckout::publishableKey()];
    }

    /**
     * After Stripe: finishes the form if the session belongs to this entry and is paid in full. Safe to call twice
     * (the return page and Stripe's webhook both may).
     */
    public function confirmPayment(Entry $entry, string $sessionId): bool
    {
        $order = $entry->meta['order'] ?? null;
        if (! $order || $entry->isDone()) {
            return (bool) $entry->isDone();
        }
        $s = app(StripeCheckout::class)->session($sessionId);
        $ok = ($s['id'] ?? null) === ($order['session'] ?? null) && (string) ($s['client_reference_id'] ?? '') === (string) $entry->id
            && ($s['payment_status'] ?? null) === 'paid' && (int) ($s['amount_total'] ?? -1) === (int) $order['total_pence'] && ($s['currency'] ?? null) === 'gbp';
        if (! $ok) {
            return false;
        }
        $entry->update(['meta' => array_merge($entry->meta ?? [], ['order' => array_merge($order, ['status' => 'paid', 'paid_pence' => (int) $s['amount_total'],
            'paid_at' => now()->toIso8601String(), 'payment_intent' => is_string($s['payment_intent'] ?? null) ? $s['payment_intent'] : null])])]);
        $errors = $this->desk->complete($entry, $entry->answers ?? []);
        if ($errors) { // paid but the answers no longer pass: keep the money's record and let Martin sort it out
            report(new \RuntimeException('Paid order '.$entry->id.' did not pass the checks: '.json_encode($errors)));
        }
        $this->finished($entry->refresh());

        return true;
    }

    /** Before finishing an order that does not need payment: keep it on the entry. */
    public function keep(Entry $entry, array $order): void
    {
        $entry->update(['meta' => array_merge($entry->meta ?? [], ['order' => $order + ['status' => $order['way'] === 'free' ? 'free' : 'manual', 'paid_pence' => 0]])]);
    }

    /** Once the form is finished: count the code and send the order to Martin's Leads. */
    public function finished(Entry $entry): void
    {
        $order = $entry->meta['order'] ?? null;
        if (! $order || ! empty($order['code_used'])) {
            SendOrderToLeads::dispatch($entry->id);

            return;
        }
        if ($order['code_id'] ?? null) {
            InviteCode::find($order['code_id'])?->useOnce();
            $entry->update(['meta' => array_merge($entry->meta, ['order' => $order + ['code_used' => true]])]);
        }
        SendOrderToLeads::dispatch($entry->id);
    }

    /** What the thank-you says, by how the order went. */
    public static function thanks(Entry $entry, string $default): string
    {
        return match ($entry->meta['order']['way'] ?? null) {
            'manual' => 'Thank you. We could not match public records to your premises straight away, so we will check by hand and contact you by email or phone. You have not paid anything.',
            'free' => 'Thank you. Your invitation covers your order. We will email you when your report is ready.',
            default => $default,
        };
    }
}
