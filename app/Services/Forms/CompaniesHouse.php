<?php

namespace App\Services\Forms;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;

/** The company search on forms, from the free Companies House API (key under Admin > Settings). */
class CompaniesHouse
{
    public const BASE = 'https://api.company-information.service.gov.uk';

    public static function ready(): bool
    {
        return filled(Setting::get('companies_house_key'));
    }

    /** @return list<array{name: string, number: string, address: string, postcode: ?string}> active companies only */
    public static function lookup(string $q, int $limit = 8): array
    {
        if (! self::ready()) {
            return [];
        }
        $response = Http::withBasicAuth((string) Setting::get('companies_house_key'), '')->timeout(8)
            ->get(self::BASE.'/search/companies', ['q' => $q, 'items_per_page' => $limit * 2]);

        return collect($response->json('items', []))
            ->filter(fn ($i) => ($i['company_status'] ?? '') === 'active')
            ->take($limit)
            ->map(fn ($i) => ['name' => (string) ($i['title'] ?? ''), 'number' => (string) ($i['company_number'] ?? ''),
                'address' => (string) ($i['address_snippet'] ?? ''), 'postcode' => $i['address']['postal_code'] ?? null])
            ->values()->all();
    }
}
