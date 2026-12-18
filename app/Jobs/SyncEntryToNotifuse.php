<?php

namespace App\Jobs;

use App\Models\Entry;
use App\Models\ReportGuide;
use App\Services\Reports\NotifuseClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Sends one finished survey to Notifuse. Kept on the entry: meta.notifuse_at when sent, meta.notifuse_error when not. */
class SyncEntryToNotifuse implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public int $entryId) {}

    public function backoff(): array
    {
        return [60, 600, 3600];
    }

    public function handle(NotifuseClient $notifuse): void
    {
        $entry = Entry::find($this->entryId);
        if (! $entry) {
            return;
        }
        $guide = ReportGuide::where('form_id', $entry->form_id)->first();
        if (($why = $notifuse->why($entry, $guide)) !== null) {
            $entry->update(['meta' => array_merge($entry->meta ?? [], ['notifuse_error' => $why])]);

            return;
        }
        try {
            $notifuse->sync($entry, $guide);
        } catch (Throwable $e) {
            $entry->update(['meta' => array_merge($entry->meta ?? [], ['notifuse_error' => mb_substr($e->getMessage(), 0, 300)])]);

            throw $e;
        }
        $meta = $entry->meta ?? [];
        unset($meta['notifuse_error']);
        $entry->update(['meta' => $meta + ['notifuse_at' => now()->toIso8601String()]]);
    }
}
