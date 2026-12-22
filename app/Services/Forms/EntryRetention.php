<?php

namespace App\Services\Forms;

use App\Models\Entry;
use App\Models\EntryDeletion;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Deletes private forms' entries when their time is up (Martin's records policy). The clock starts at the last
 * session, or when the form was finished if no session date is recorded. Admins get NOTICE_DAYS days' notice and can put an
 * entry on hold. Every deletion, and every failed one, is recorded without its contents.
 */
class EntryRetention
{
    public const NOTICE_DAYS = 7;

    /** Forms nobody finished never became a client record, so they go after a year at most. */
    public const UNFINISHED_MONTHS = 12;

    /** The day an entry may be deleted, or null when its form keeps entries. Takes no account of a hold. */
    public function dueOn(Entry $entry): ?Carbon
    {
        $form = $entry->form;
        $months = (int) $form->delete_entries_after_months;
        if (! $form->private_answers || $months < 1) {
            return null;
        }
        if (! $entry->isDone() && ! $entry->last_session_on) {
            $months = min($months, self::UNFINISHED_MONTHS);
        }
        $from = collect([$entry->isDone() ? $entry->completed_at : $entry->last_activity_at, $entry->last_session_on])->filter()->max() ?? $entry->created_at;

        return $from->copy()->addMonthsNoOverflow($months)->startOfDay();
    }

    /** @return array{noticed: int, deleted: int, failed: int} */
    public function run(): array
    {
        $done = ['noticed' => 0, 'deleted' => 0, 'failed' => 0];
        Entry::with('form')->whereHas('form', fn ($q) => $q->where('private_answers', true)->whereNotNull('delete_entries_after_months'))
            ->eachById(function (Entry $entry) use (&$done) {
                try {
                    $what = $this->check($entry);
                } catch (Throwable $e) {
                    report($e);
                    $what = 'failed';
                    $this->tell($entry, 'An entry could not be deleted', 'It was due to go and is still there. It will be tried again tomorrow.', 'danger');
                }
                if ($what) {
                    $done[$what]++;
                }
            });

        return $done;
    }

    /** One entry's turn: 'noticed', 'deleted' or null when there was nothing to do. */
    private function check(Entry $entry): ?string
    {
        $today = now()->startOfDay();
        if ($entry->hold_reason) {
            if ($entry->hold_until?->lte($today) && ! $entry->hold_reminded_at?->gte($entry->hold_until)) {
                $entry->update(['hold_reminded_at' => now()]);
                $this->tell($entry, 'A hold needs looking at', 'This entry is kept past its time because of a hold. Set a new date or end the hold.', 'warning');
            }

            return null;
        }
        $due = $this->dueOn($entry);
        if (! $entry->isDone() && blank($entry->answers) && blank($entry->prefill) && $entry->files()->doesntExist()) {
            if ($due->gt($today)) {
                return null;
            }
            $this->delete($entry, 'empty');

            return 'deleted';
        }
        if ($due->copy()->subDays(self::NOTICE_DAYS)->gt($today)) {
            if ($entry->deletion_notice_at) {
                $entry->update(['deletion_notice_at' => null]); // its date moved, so it gets a fresh notice later
            }

            return null;
        }
        if (! $entry->deletion_notice_at) {
            $on = $due->max($today->copy()->addDays(self::NOTICE_DAYS));
            $entry->update(['deletion_notice_at' => now()]);
            $this->tell($entry, 'An entry will be deleted on '.$on->format('j F Y'), ($entry->last_session_on ? '' : 'No last session date is recorded. ')
                .'Open it to set the last session date or put it on hold.', 'warning');

            return 'noticed';
        }
        if ($due->gt($today) || $entry->deletion_notice_at->copy()->startOfDay()->addDays(self::NOTICE_DAYS)->gt($today)) {
            return null;
        }
        $this->delete($entry, 'schedule');

        return 'deleted';
    }

    /** Deletes an entry with its documents, report and history for good. Throws, and records the failure, if anything is left. */
    public function delete(Entry $entry, string $reason, ?User $by = null): void
    {
        $log = ['workspace_id' => $entry->form->workspace_id, 'form_id' => $entry->form_id, 'entry_id' => $entry->id, 'form_name' => $entry->form->name,
            'files' => $entry->files()->whereNull('deleted_at')->count(), 'reason' => $reason, 'user_id' => $by?->id];
        try {
            $disk = Storage::disk('local');
            $disk->deleteDirectory('entries/'.$entry->id);
            if ($pdf = $entry->report?->pdf_path) {
                $disk->delete($pdf);
            }
            if ($disk->exists('entries/'.$entry->id) || ($pdf && $disk->exists($pdf))) {
                throw new RuntimeException("Entry {$entry->id}: its documents could not be deleted.");
            }
            $entry->delete(); // its files, events and report rows go with it
        } catch (Throwable $e) {
            EntryDeletion::create($log + ['ok' => false]);
            throw $e;
        }
        EntryDeletion::create($log + ['ok' => true]);
    }

    /** Records the last session, which restarts the clock. With $everywhere, also on this person's other private entries (matched by email). */
    public function setLastSession(Entry $entry, Carbon $date, bool $everywhere): int
    {
        $entries = $everywhere ? $this->samePerson($entry) : collect([$entry]);
        $entries->each(fn (Entry $e) => $e->update(['last_session_on' => $date, 'deletion_notice_at' => null]));

        return $entries->count();
    }

    public function hold(Entry $entry, string $reason, Carbon $until): void
    {
        $entry->update(['hold_reason' => $reason, 'hold_until' => $until, 'hold_reminded_at' => null, 'deletion_notice_at' => null]);
    }

    public function release(Entry $entry): void
    {
        $entry->update(['hold_reason' => null, 'hold_until' => null, 'hold_reminded_at' => null, 'deletion_notice_at' => null]);
    }

    /** @return Collection<int, Entry> this entry and the same person's others; emails are encrypted, so they are compared here and not in the database */
    private function samePerson(Entry $entry): Collection
    {
        $email = Str::lower((string) $entry->email);
        if ($email === '') {
            return collect([$entry]);
        }

        return Entry::with('form')->whereHas('form', fn ($q) => $q->where('private_answers', true)->where('workspace_id', $entry->form->workspace_id))
            ->get()->filter(fn (Entry $e) => Str::lower((string) $e->email) === $email)->values();
    }

    /** A bell notification for the admins. Names the form and the entry number only. */
    private function tell(Entry $entry, string $title, string $body, string $status): void
    {
        Notification::make()->status($status)->title($title)->body($entry->form->name.', entry '.$entry->id.'. '.$body)
            ->actions([Action::make('view')->label('Open entry')->url(url('/admin/entries/'.$entry->id))->markAsRead()])
            ->sendToDatabase(User::where('is_admin', true)->where('workspace_id', $entry->form->workspace_id)->get());
    }
}
