<?php

namespace App\Jobs;

use App\Models\Entry;
use App\Services\Forms\FormDesk;
use App\Services\Forms\FormSchema;
use App\Support\PublicUrl;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Adds a finished entry as a row in the form's Google Sheet, through a Google Apps Script web app the owner
 * pasted into the form's settings (free, no Google sign-in on our side). Columns are the questions' labels.
 */
class SendEntryToSheet implements ShouldQueue
{
    use Queueable;

    public const URL_PATTERN = '#^https://script\.google\.com/macros/s/[A-Za-z0-9_-]{10,200}/exec$#';

    public int $tries = 4;

    public function __construct(public int $entryId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800];
    }

    /** One row: when, entry number, status, email, then each question's answer under its label. */
    public static function row(Entry $entry): array
    {
        $desk = app(FormDesk::class);
        $row = ['Submitted' => $entry->completed_at?->timezone('Europe/London')->format('Y-m-d H:i'), 'Entry' => $entry->id,
            'Status' => $entry->statusLabel(), 'Email' => $entry->email, 'Website' => $entry->site?->name];
        foreach ($entry->fields() as $f) {
            if (! FormSchema::isDisplay($f) && $f['type'] !== 'signature') {
                $label = Str::limit($f['label'], 90, '');
                $row[isset($row[$label]) ? $label.' ('.$f['key'].')' : $label] = $desk->display($f, $entry->answers[$f['key']] ?? null, $entry);
            }
        }
        if ($entry->hasResults()) {
            $row['Results'] = collect($entry->scores['results'] ?? [])->pluck('title')->implode('; ');
        }

        return $row;
    }

    public function handle(): void
    {
        $entry = Entry::with('form', 'files', 'site')->find($this->entryId);
        $url = trim((string) $entry?->form?->sheet_url);
        if (! $entry || $entry->form->private_answers || ! preg_match(self::URL_PATTERN, $url)) {
            return;
        }
        try {
            PublicUrl::assert($url);
            $response = Http::timeout(20)->withOptions(['allow_redirects' => false])
                ->withBody(json_encode(self::row($entry), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'application/json')->post($url);
            // Apps Script adds the row, then answers with a redirect to its reply, so a redirect counts as done.
            if (! $response->successful() && ! $response->redirect()) {
                throw new RuntimeException('Google answered '.$response->status().'.');
            }
            $entry->update(['sheet_sent_at' => now(), 'sheet_error' => null]);
        } catch (Throwable $e) {
            $entry->update(['sheet_error' => Str::limit($e->getMessage(), 240)]);
            throw $e;
        }
    }
}
