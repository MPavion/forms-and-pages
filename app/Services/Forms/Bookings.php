<?php

namespace App\Services\Forms;

use App\Models\Entry;
use App\Models\Setting;
use App\Support\PublicUrl;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Martin's booking calendar (Easy!Appointments on bookings.pavion.net), for forms with an "appointment" question.
 * We read the free times and make the booking through its API; it then sends its own confirmation emails and fills in
 * Google Calendar. The address, API token, service and provider are entered under Admin > Settings.
 */
class Bookings
{
    /** The calendar gives its times on the provider's clock, which is the UK's. */
    public const TZ = 'Europe/London';

    public const DAYS = 21;

    public static function ready(): bool
    {
        return filled(Setting::get('bookings_url')) && filled(Setting::get('bookings_token'))
            && (int) Setting::get('bookings_service_id') > 0 && (int) Setting::get('bookings_provider_id') > 0;
    }

    public static function field(Entry $entry): ?array
    {
        return collect($entry->fields())->firstWhere('type', 'appointment');
    }

    /**
     * Free times over the next three weeks, days with none left out.
     *
     * @return list<array{date: string, label: string, times: list<string>}>
     */
    public function times(): array
    {
        throw_unless(self::ready(), RuntimeException::class, 'The booking calendar is not set up under Settings.');

        return Cache::remember('bookings-times', now()->addMinute(), function () {
            $from = now(self::TZ)->startOfDay();
            $out = [];
            $days = collect(range(0, self::DAYS - 1))->map(fn ($i) => $from->copy()->addDays($i));
            $url = $this->url('availabilities');
            $answers = Http::pool(fn (Pool $pool) => $days->map(fn ($day) => $this->prepare($pool->as($day->toDateString()))
                ->get($url, $this->slot($day->toDateString())))->all());
            foreach ($days as $day) {
                $r = $answers[$day->toDateString()];
                if (! $r instanceof Response || ! $r->successful()) {
                    throw new RuntimeException('The booking calendar did not give its free times.');
                }
                if ($times = self::tidy((array) $r->json())) {
                    $out[] = ['date' => $day->toDateString(), 'label' => $day->format('l j F'), 'times' => $times];
                }
            }

            return $out;
        });
    }

    /** Is "2027-01-05 10:00" still free? Always asked afresh. */
    public function isFree(string $when): bool
    {
        [$date, $time] = explode(' ', $when);

        return in_array($time, $this->free($date), true);
    }

    /** Books it and returns what we keep on the entry. */
    public function book(Entry $entry, array $answers, string $when): array
    {
        $by = collect($entry->fields())->filter(fn ($f) => isset($f['prefill']))->mapWithKeys(fn ($f) => [$f['prefill'] => trim((string) (is_scalar($answers[$f['key']] ?? null) ? $answers[$f['key']] : ''))]);
        $made = $this->call('post', 'appointments', [
            'start' => $when.':00', 'customerId' => $this->customer($by->all()),
            'providerId' => (int) Setting::get('bookings_provider_id'), 'serviceId' => (int) Setting::get('bookings_service_id'),
            'notes' => trim(($by['company_name'] ?? '')."\nBooked with the form \"".$entry->form->name.'". Their documents are in Forms and Pages, entry '.$entry->id.'.'),
        ]);
        if (empty($made['id'])) {
            throw new RuntimeException('The booking calendar did not confirm the booking.');
        }
        Cache::forget('bookings-times');
        $utc = fn (?string $v) => $v ? Carbon::parse($v, self::TZ)->utc()->toIso8601String() : null;

        return ['id' => (int) $made['id'], 'starts_at' => $utc($made['start'] ?? $when), 'ends_at' => $utc($made['end'] ?? null)];
    }

    public static function label(string $startsAt): string
    {
        return Carbon::parse($startsAt)->setTimezone(self::TZ)->format('l j F Y \a\t H:i');
    }

    /** What the calendar offers, with the numbers to enter under Settings. */
    public function check(): string
    {
        $list = fn (array $rows, callable $name) => collect($rows)->map(fn ($r) => $r['id'].' = '.trim($name($r)))->implode(', ') ?: 'none';

        return 'Services: '.$list($this->call('get', 'services'), fn ($s) => (string) ($s['name'] ?? ''))
            .'. People: '.$list($this->call('get', 'providers'), fn ($p) => ($p['firstName'] ?? '').' '.($p['lastName'] ?? '')).'.';
    }

    /** @return list<string> */
    private function free(string $date): array
    {
        return self::tidy($this->call('get', 'availabilities', $this->slot($date)));
    }

    private function slot(string $date): array
    {
        return ['providerId' => (int) Setting::get('bookings_provider_id'), 'serviceId' => (int) Setting::get('bookings_service_id'), 'date' => $date];
    }

    /** @return list<string> */
    private static function tidy(array $times): array
    {
        return array_values(array_filter($times, fn ($t) => is_string($t) && preg_match('/^\d{2}:\d{2}$/', $t)));
    }

    /** The calendar keeps one customer per email address, so someone who booked before is used again. */
    private function customer(array $by): int
    {
        $email = mb_strtolower($by['email'] ?? '');
        $found = collect($this->call('get', 'customers', ['q' => $email, 'length' => 100]))
            ->first(fn ($c) => is_array($c) && mb_strtolower((string) ($c['email'] ?? '')) === $email);
        $id = $found['id'] ?? $this->call('post', 'customers', ['firstName' => $by['first_name'] ?? '', 'lastName' => $by['last_name'] ?? '',
            'email' => $email, 'phone' => $by['mobile'] ?? '', 'timezone' => self::TZ])['id'] ?? null;

        return (int) ($id ?: throw new RuntimeException('The booking calendar did not save the person.'));
    }

    private function call(string $method, string $path, array $data = []): array
    {
        $r = $this->prepare(Http::createPendingRequest())->{$method}($this->url($path), $data);
        if (! $r->successful()) {
            throw new RuntimeException('The booking calendar answered '.$r->status().' for '.$path.'.');
        }

        return (array) $r->json();
    }

    private function url(string $path): string
    {
        throw_unless(filled(Setting::get('bookings_url')) && filled(Setting::get('bookings_token')), RuntimeException::class, 'The booking calendar is not set up under Settings.');
        $url = rtrim((string) Setting::get('bookings_url'), '/').'/index.php/api/v1/'.$path;
        PublicUrl::assert($url);

        return $url;
    }

    private function prepare(PendingRequest $request): PendingRequest
    {
        return $request->timeout(10)->acceptJson()->withToken((string) Setting::get('bookings_token'))->withoutRedirecting();
    }
}
