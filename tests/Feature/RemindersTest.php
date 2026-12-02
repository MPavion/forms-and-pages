<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Form;
use App\Models\Suppression;
use App\Services\Forms\FormDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RemindersTest extends TestCase
{
    use RefreshDatabase;

    private function stalled(Form $form, array $extra = []): Entry
    {
        $entry = app(FormDesk::class)->start($form);
        $entry->forceFill($extra + ['status' => 'started', 'email' => 'sam@example.com', 'page_reached' => 1,
            'last_activity_at' => now()->subHours(3)])->save();

        return $entry;
    }

    public function test_first_reminder_marks_the_entry_abandoned(): void
    {
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00', 'Europe/London'));
        $form = $this->makeForm();
        $entry = $this->stalled($form);

        $this->assertSame(1, app(FormDesk::class)->remind());

        $entry->refresh();
        $this->assertNotNull($entry->abandoned_at);
        $this->assertSame(1, $entry->reminders_sent);
        $this->assertSame(0, app(FormDesk::class)->remind(), 'The next one waits for reminder_every_days.');
    }

    public function test_no_reminders_at_night(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 21:30', 'Europe/London'));
        $this->stalled($this->makeForm());
        $this->assertSame(0, app(FormDesk::class)->remind());
    }

    public function test_no_reminders_to_suppressed_unsubscribed_or_finished_entries_or_past_the_limit(): void
    {
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00', 'Europe/London'));
        $form = $this->makeForm(['max_reminders' => 1]);
        $this->stalled($form, ['email' => 'blocked@example.com']);
        Suppression::add($form->workspace_id, 'blocked@example.com', 'manual');
        $this->stalled($form, ['unsubscribed_at' => now()]);
        $this->stalled($form, ['status' => 'completed', 'completed_at' => now()]);
        $this->stalled($form, ['reminders_sent' => 1]);
        $this->stalled($form, ['email' => null]);

        $this->assertSame(0, app(FormDesk::class)->remind());
    }

    public function test_coming_back_clears_abandoned(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00', 'Europe/London'));
        $form = $this->makeForm();
        $entry = $this->stalled($form, ['abandoned_at' => now()]);

        app(FormDesk::class)->progress($entry, ['first_name' => 'Sam'], 2);

        $this->assertNull($entry->fresh()->abandoned_at);
    }
}
