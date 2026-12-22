<?php

namespace App\Jobs;

use App\Models\Entry;
use App\Services\Forms\FormWebhook;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/** Sends a form's webhook in the background, retrying a few times if the other side is down. */
class SendFormWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public int $entryId, public string $event) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800];
    }

    public function handle(FormWebhook $webhook): void
    {
        $entry = Entry::with('form', 'version')->find($this->entryId);
        if (! $entry || ! $entry->form?->webhook_url || $entry->form->private_answers) {
            return;
        }
        try {
            $webhook->send($entry, $this->event);
            $entry->update(['webhook_sent_at' => now(), 'webhook_error' => null]);
        } catch (Throwable $e) {
            $entry->update(['webhook_error' => Str::limit($this->event.': '.$e->getMessage(), 240)]);
            throw $e;
        }
    }
}
