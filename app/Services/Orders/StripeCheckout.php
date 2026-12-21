<?php

namespace App\Services\Orders;

use App\Models\Entry;
use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Card payments with Stripe's embedded checkout, shown inside the form (Martin, 2026-12-21). We call Stripe's API
 * directly (no extra library). Keys are entered under Admin > Settings; the publishable key is the only one sent to browsers.
 */
class StripeCheckout
{
    public const API = 'https://api.stripe.com/v1';

    /** How old a webhook's timestamp may be, in seconds. */
    public const TOLERANCE = 300;

    public static function ready(): bool
    {
        return filled(Setting::get('stripe_secret_key')) && filled(Setting::get('stripe_publishable_key'));
    }

    public static function publishableKey(): ?string
    {
        return Setting::get('stripe_publishable_key');
    }

    /** @return array{id: string, client_secret: string} */
    public function create(Entry $entry, array $order, string $returnUrl): array
    {
        $params = [
            'mode' => 'payment', 'ui_mode' => 'embedded', 'return_url' => $returnUrl,
            'client_reference_id' => (string) $entry->id,
            'metadata' => ['entry_id' => (string) $entry->id, 'form' => $entry->form?->slug],
            'payment_intent_data' => ['description' => mb_substr(($order['business']['name'] ?? 'Order').': '.implode(', ', array_column($order['items'], 'label')), 0, 300),
                'metadata' => ['entry_id' => (string) $entry->id]],
            'line_items' => array_map(fn ($i) => ['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => $i['price_pence'],
                'product_data' => ['name' => mb_substr($i['label'], 0, 250)]]], array_values(array_filter($order['items'], fn ($i) => $i['price_pence'] > 0))),
        ];
        if ($entry->email) {
            $params['customer_email'] = $entry->email;
        }
        $r = $this->http()->asForm()->post(self::API.'/checkout/sessions', $params);
        if (! $r->successful() || ! $r->json('client_secret')) {
            throw new RuntimeException('Stripe did not start the payment ('.$r->status().'): '.mb_substr((string) $r->json('error.message'), 0, 200));
        }

        return ['id' => (string) $r->json('id'), 'client_secret' => (string) $r->json('client_secret')];
    }

    public function session(string $id): array
    {
        abort_unless(preg_match('/^cs_[A-Za-z0-9_]{10,200}$/', $id), 404);
        $r = $this->http()->get(self::API.'/checkout/sessions/'.$id);
        if (! $r->successful()) {
            throw new RuntimeException('Stripe did not find the payment ('.$r->status().').');
        }

        return (array) $r->json();
    }

    /** The event, when the Stripe-Signature header proves Stripe sent it; null otherwise. */
    public static function verifiedEvent(string $payload, ?string $header): ?array
    {
        $secret = Setting::get('stripe_webhook_secret');
        if (! $secret || ! $header) {
            return null;
        }
        $parts = [];
        foreach (explode(',', $header) as $p) {
            [$k, $v] = array_pad(explode('=', trim($p), 2), 2, '');
            $parts[$k][] = $v;
        }
        $t = (int) ($parts['t'][0] ?? 0);
        if (abs(time() - $t) > self::TOLERANCE) {
            return null;
        }
        $expected = hash_hmac('sha256', $t.'.'.$payload, $secret);
        foreach ($parts['v1'] ?? [] as $sig) {
            if (hash_equals($expected, $sig)) {
                return json_decode($payload, true) ?: null;
            }
        }

        return null;
    }

    private function http(): PendingRequest
    {
        $key = Setting::get('stripe_secret_key') ?? throw new RuntimeException('Stripe is not set up under Settings.');

        return Http::timeout(20)->withBasicAuth($key, '');
    }
}
