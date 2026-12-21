<?php

namespace App\Services\Orders;

use App\Models\Setting;
use App\Support\PublicUrl;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Martin's Leads, for paid order forms: "Is this your business?" matches with the public records found for each,
 * the report order, and the documents for a Contract Check. Address and report key are entered under Admin > Settings.
 */
class LeadsClient
{
    public static function ready(): bool
    {
        return filled(Setting::get('leads_url')) && filled(Setting::get('leads_report_key'));
    }

    /** @return array{matches: list<array>, unavailable: list<string>} */
    public function premises(string $name, string $postcode): array
    {
        $key = 'leads-premises:'.md5(mb_strtolower(trim($name)).'|'.strtoupper(preg_replace('/\s+/', '', $postcode)));

        return Cache::remember($key, now()->addMinutes(30), function () use ($name, $postcode) {
            $r = $this->http()->get($this->url('/api/v1/premises'), ['name' => mb_substr($name, 0, 120), 'postcode' => $postcode]);
            if ($r->status() === 422) {
                return ['matches' => [], 'unavailable' => []];
            }
            if (! $r->successful()) {
                throw new RuntimeException('Martin\'s Leads did not answer the business search ('.$r->status().').');
            }

            // Leads answers with `candidates` (best first).
            $found = $r->json('candidates', $r->json('matches', []));

            return ['matches' => array_values(array_filter((array) $found, 'is_array')), 'unavailable' => (array) $r->json('unavailable', [])];
        });
    }

    public function requestReport(array $payload): array
    {
        $r = $this->http()->post($this->url('/api/v1/reports'), $payload);
        if (! $r->successful()) {
            throw new RuntimeException('Martin\'s Leads did not take the order ('.$r->status().'): '.mb_substr((string) $r->body(), 0, 300));
        }

        return (array) $r->json();
    }

    /** @param list<array{path: string, name: string}> $files */
    public function sendDocuments(int $reportId, array $files): array
    {
        $request = $this->http()->asMultipart();
        foreach ($files as $f) {
            $request->attach('files[]', Storage::disk('local')->get($f['path']), $f['name']);
        }
        $r = $request->post($this->url("/api/v1/reports/{$reportId}/documents"));
        if (! $r->successful()) {
            throw new RuntimeException('Martin\'s Leads did not take the documents ('.$r->status().'): '.mb_substr((string) $r->body(), 0, 300));
        }

        return (array) $r->json();
    }

    private function url(string $path): string
    {
        $url = rtrim((string) Setting::get('leads_url'), '/').$path;
        PublicUrl::assert($url);

        return $url;
    }

    private function http(): PendingRequest
    {
        throw_unless(self::ready(), RuntimeException::class, 'Martin\'s Leads is not set up under Settings.');

        return Http::timeout(20)->acceptJson()->withToken((string) Setting::get('leads_report_key'))->withoutRedirecting();
    }
}
