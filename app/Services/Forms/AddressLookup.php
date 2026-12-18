<?php

namespace App\Services\Forms;

use Illuminate\Support\Facades\Http;

/**
 * Address suggestions as people type, free: a UK postcode is looked up with postcodes.io (town and county), anything
 * else with Photon (OpenStreetMap data, komoot's free public service, fair use). People can always type the address
 * themselves; the suggestions only save typing.
 */
class AddressLookup
{
    public const PHOTON = 'https://photon.komoot.io/api/';

    public const POSTCODES = 'https://api.postcodes.io/postcodes/';

    /** @return list<array{label: string, address: string, postcode: ?string}> */
    public static function search(string $q, int $limit = 6): array
    {
        $q = trim(mb_substr($q, 0, 120));
        if (mb_strlen($q) < 3) {
            return [];
        }
        if ($pc = FormSchema::normalisePostcode($q)) {
            $r = Http::timeout(6)->get(self::POSTCODES.rawurlencode($pc))->json('result');
            if (is_array($r)) {
                $parts = array_values(array_filter([$r['admin_ward'] ?? null, $r['admin_district'] ?? null, $pc, $r['country'] ?? null]));

                return [['label' => implode(', ', $parts), 'address' => implode("\n", $parts), 'postcode' => $pc]];
            }
        }
        $features = Http::timeout(6)->get(self::PHOTON, ['q' => $q, 'limit' => $limit, 'lang' => 'en'])->json('features', []);

        return collect(is_array($features) ? $features : [])->map(function ($f) {
            $p = $f['properties'] ?? [];
            $street = trim(($p['housenumber'] ?? '').' '.($p['street'] ?? ''));
            $lines = array_values(array_unique(array_filter([
                ($p['type'] ?? '') === 'house' || $street === '' ? ($p['name'] ?? null) : null,
                $street ?: null, $p['district'] ?? null, $p['city'] ?? ($p['town'] ?? ($p['village'] ?? null)), $p['county'] ?? null,
                $p['postcode'] ?? null, $p['country'] ?? null,
            ], fn ($v) => is_string($v) && $v !== '')));

            return $lines ? ['label' => implode(', ', $lines), 'address' => implode("\n", $lines), 'postcode' => $p['postcode'] ?? null] : null;
        })->filter()->unique('label')->take($limit)->values()->all();
    }
}
