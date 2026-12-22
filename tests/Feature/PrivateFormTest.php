<?php

namespace Tests\Feature;

use App\Filament\Resources\Entries\Pages\ViewEntry;
use App\Filament\Resources\Forms\Pages\EditForm;
use App\Jobs\SendEntryToSheet;
use App\Jobs\SendFormWebhook;
use App\Models\Entry;
use App\Models\EntryDeletion;
use App\Models\Form;
use App\Models\ReportGuide;
use App\Models\Site;
use App\Models\Workspace;
use App\Services\Forms\EntryRetention;
use App\Services\Forms\FormDesk;
use App\Services\Reports\ReportDesk;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Private forms: encrypted answers, kept from AI and other systems, deleted on schedule with notice and holds. */
class PrivateFormTest extends TestCase
{
    use RefreshDatabase;

    private function privateForm(array $attributes = []): Form
    {
        return $this->makeForm($attributes + ['name' => 'Client questionnaire', 'private_answers' => true, 'delete_entries_after_months' => 24,
            'steps' => [['title' => 'You', 'fields' => [
                ['key' => 'first_name', 'type' => 'text', 'label' => 'First name', 'required' => true, 'prefill' => 'first_name'],
                ['key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true, 'prefill' => 'email'],
                ['key' => 'health', 'type' => 'textarea', 'label' => 'Anything about your health?'],
            ]]]]);
    }

    private function finish(Form $form, string $email = 'sam@example.test'): Entry
    {
        $entry = app(FormDesk::class)->start($form, ['utm_source' => 'made-up-source']);
        $this->assertSame([], app(FormDesk::class)->complete($entry, ['first_name' => 'Samphire', 'email' => $email, 'health' => 'Made-up asthma']));

        return $entry->refresh();
    }

    private function raw(Entry $entry): string
    {
        return json_encode(DB::table('entries')->find($entry->id));
    }

    public function test_answers_are_encrypted_in_the_database_and_read_normally(): void
    {
        $entry = $this->finish($this->privateForm());

        foreach (['Samphire', 'asthma', 'sam@example', 'made-up-source'] as $secret) {
            $this->assertStringNotContainsString($secret, $this->raw($entry));
        }
        $this->assertSame('Made-up asthma', $entry->answers['health']);
        $this->assertSame('sam@example.test', $entry->email);
        $this->assertSame('made-up-source', $entry->meta['utm_source']);
    }

    public function test_answers_saved_part_way_are_encrypted_too_and_the_person_can_come_back(): void
    {
        $form = $this->privateForm();
        $entry = app(FormDesk::class)->start($form);
        $this->postJson("/f/{$form->slug}/{$entry->token}/save", ['answers' => ['health' => 'Made-up asthma', 'email' => 'sam@example.test'], 'page' => 1])->assertOk();

        $this->assertStringNotContainsString('asthma', $this->raw($entry));
        $this->get("/f/{$form->slug}/{$entry->token}")->assertOk()->assertSee('Made-up asthma');
    }

    public function test_ordinary_forms_are_stored_as_before(): void
    {
        $form = $this->makeForm();
        $entry = app(FormDesk::class)->start($form);
        app(FormDesk::class)->progress($entry, ['first_name' => 'Samphire'], 1);

        $this->assertSame('{"first_name":"Samphire"}', DB::table('entries')->value('answers'));
    }

    public function test_making_a_form_private_encrypts_the_entries_it_already_has(): void
    {
        $form = $this->makeForm();
        $entry = app(FormDesk::class)->start($form);
        app(FormDesk::class)->progress($entry, ['first_name' => 'Samphire', 'email' => 'sam@example.test'], 1);
        DB::table('entries')->update(['updated_at' => '2026-01-05 10:00:00']);

        $form->update(['private_answers' => true, 'delete_entries_after_months' => 24]);

        $this->assertStringNotContainsString('Samphire', $this->raw($entry));
        $this->assertStringNotContainsString('sam@example', $this->raw($entry));
        $this->assertSame('Samphire', $entry->fresh()->answers['first_name']);
        $this->assertSame('2026-01-05', $entry->fresh()->updated_at->toDateString());
    }

    public function test_answers_that_cannot_be_decrypted_are_an_error_not_an_empty_form(): void
    {
        $entry = $this->finish($this->privateForm());
        DB::table('entries')->update(['answers' => 'enc:broken']);

        $this->expectException(DecryptException::class);
        $entry->fresh()->answers;
    }

    public function test_the_brain_sees_how_many_but_never_who_or_what(): void
    {
        $form = $this->privateForm();
        $entry = $this->finish($form);
        $key = Workspace::main()->newBrainKey();

        $list = $this->withToken($key)->getJson("/api/v1/brain/forms/{$form->slug}/entries?q=sam")->assertOk()
            ->assertJsonPath('private', true)->assertJsonPath('total', 1)->assertJsonPath('entries', []);
        $one = $this->withToken($key)->getJson("/api/v1/brain/entries/{$entry->id}")->assertForbidden();
        foreach ([$list, $one] as $res) {
            $this->assertStringNotContainsString('Samphire', $res->getContent());
            $this->assertStringNotContainsString('asthma', $res->getContent());
        }
        $this->withToken($key)->getJson("/api/v1/brain/forms/{$form->slug}")->assertOk()->assertJsonPath('private', true);
    }

    public function test_the_brain_cannot_make_a_form_public_again(): void
    {
        $form = $this->privateForm();
        $this->withToken(Workspace::main()->newBrainKey())
            ->patchJson("/api/v1/brain/forms/{$form->slug}", ['headline' => 'New', 'private_answers' => false, 'delete_entries_after_months' => null])->assertOk();

        $this->assertTrue($form->fresh()->private_answers);
        $this->assertSame(24, (int) $form->fresh()->delete_entries_after_months);
    }

    public function test_the_leads_key_cannot_read_an_entry_or_its_documents(): void
    {
        $entry = $this->finish($this->privateForm());
        $file = $entry->files()->create(['field' => 'x', 'path' => 'entries/1/x.pdf', 'name' => 'x.pdf']);
        $key = Workspace::main()->newApiKey();

        $this->withToken($key)->getJson("/api/v1/entries/{$entry->id}")->assertForbidden();
        $this->withToken($key)->getJson("/api/v1/entries/{$entry->id}/files/{$file->id}")->assertForbidden();
    }

    public function test_nothing_is_sent_to_other_systems_or_an_ai(): void
    {
        Queue::fake();
        $form = $this->privateForm(['webhook_url' => 'https://example.com/hook', 'sheet_url' => 'https://script.google.com/macros/s/abcdefghijklmnop/exec', 'remember_me' => true]);
        $guide = new ReportGuide(['form_id' => $form->id, 'active' => true, 'guide' => 'Write a report.', 'min_answers' => 1]);
        $guide->save();
        $entry = $this->finish($form);

        Queue::assertNotPushed(SendFormWebhook::class);
        Queue::assertNotPushed(SendEntryToSheet::class);
        $this->assertNull($entry->report);
        $this->assertFalse($form->remembersPeople());
        $this->assertStringContainsString('private', app(ReportDesk::class)->tooThin($entry, $guide));
        $this->expectExceptionMessage('never go to an AI');
        app(ReportDesk::class)->compose($entry, $guide);
    }

    public function test_the_owner_is_told_one_arrived_and_nothing_else(): void
    {
        $entry = $this->finish($this->privateForm(['notify_emails' => 'owner@example.test']));

        $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage())
            ->first(fn ($m) => $m->getTo()[0]->getAddress() === 'owner@example.test');
        $this->assertNotNull($mail);
        $text = $mail->getSubject().$mail->getTextBody().collect($mail->getReplyTo())->map->getAddress()->implode(' ');
        $this->assertStringContainsString('/admin/entries/'.$entry->id, $text);
        foreach (['Samphire', 'asthma', 'sam@example.test'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }

    public function test_a_finished_private_form_never_shows_or_changes_its_answers_by_link(): void
    {
        $form = $this->privateForm();
        $entry = $this->finish($form);

        foreach (['', '?upload=1'] as $q) {
            $this->get("/f/{$form->slug}/{$entry->token}{$q}")->assertOk()->assertDontSee('asthma')->assertDontSee('Samphire');
        }
        $this->postJson("/f/{$form->slug}/{$entry->token}/save", ['answers' => ['health' => 'Changed'], 'page' => 1]);
        $this->postJson("/f/{$form->slug}/{$entry->token}/complete", ['answers' => ['health' => 'Changed']]);
        $this->assertSame('Made-up asthma', $entry->fresh()->answers['health']);
    }

    public function test_the_privacy_notice_says_how_long_answers_are_kept(): void
    {
        $this->get('/f/'.$this->privateForm()->slug.'/privacy')->assertOk()->assertSee('permanently deleted 2 years after your last session');
        $this->get('/f/'.$this->makeForm()->slug.'/privacy')->assertOk()->assertDontSee('last session');
    }

    public function test_an_entry_is_deleted_two_years_after_the_last_session_with_a_weeks_notice(): void
    {
        Storage::fake('local');
        $this->travelTo('2027-01-10 09:00');
        $admin = $this->admin();
        $entry = $this->finish($this->privateForm());
        Storage::disk('local')->put('entries/'.$entry->id.'/a.pdf', 'x');
        $entry->files()->create(['field' => 'x', 'path' => 'entries/'.$entry->id.'/a.pdf', 'name' => 'a.pdf']);
        app(EntryRetention::class)->setLastSession($entry, Carbon::parse('2027-04-01'), true);
        $before = $admin->notifications()->count();

        $this->travelTo('2029-03-24 03:30'); // two years after it was finished has passed; the session date counts
        $this->artisan('forms:delete-old-entries')->assertSuccessful();
        $this->assertSame($before, $admin->notifications()->count());

        $this->travelTo('2029-03-25 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->artisan('forms:delete-old-entries'); // one notice, however often it runs
        $this->assertSame($before + 1, $admin->notifications()->count());
        $this->assertStringContainsString('1 April 2029', json_encode($admin->notifications()->get()->pluck('data')));
        $this->assertStringNotContainsString('Samphire', json_encode($admin->notifications()->get()->pluck('data')));

        $this->travelTo('2029-03-31 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->assertNotNull($entry->fresh());

        $this->travelTo('2029-04-01 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->assertNull($entry->fresh());
        $this->assertFalse(Storage::disk('local')->exists('entries/'.$entry->id));
        $this->assertSame(0, DB::table('entry_files')->count() + DB::table('form_events')->where('entry_id', $entry->id)->count());
        $log = EntryDeletion::sole();
        $this->assertTrue($log->ok);
        $this->assertSame(['schedule', 1, $entry->id], [$log->reason, $log->files, $log->entry_id]);
    }

    public function test_an_overdue_entry_still_gets_a_full_weeks_notice(): void
    {
        $this->travelTo('2024-01-01 09:00');
        $entry = $this->finish($this->privateForm());
        $this->travelTo('2027-01-01 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->travelTo('2027-01-07 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->assertNotNull($entry->fresh());
        $this->travelTo('2027-01-08 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->assertNull($entry->fresh());
    }

    public function test_a_hold_stops_deletion_and_ending_it_gives_fresh_notice(): void
    {
        $this->travelTo('2027-01-01 09:00');
        $admin = $this->admin();
        $entry = $this->finish($this->privateForm());
        $retention = app(EntryRetention::class);
        $retention->hold($entry, 'Made-up complaint', Carbon::parse('2030-01-01'));
        $this->assertStringNotContainsString('complaint', $this->raw($entry));

        $before = $admin->notifications()->count();
        $this->travelTo('2030-01-01 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->artisan('forms:delete-old-entries');
        $this->assertNotNull($entry->fresh());
        $this->assertSame($before + 1, $admin->notifications()->count()); // time to look at the hold

        $retention->release($entry->fresh());
        $this->artisan('forms:delete-old-entries');
        $this->assertNotNull($entry->fresh());
        $this->travelTo('2030-01-08 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->assertNull($entry->fresh());
    }

    public function test_a_new_session_after_the_notice_keeps_the_entry(): void
    {
        $this->travelTo('2027-01-01 09:00');
        $entry = $this->finish($this->privateForm());
        $this->travelTo('2028-12-28 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->assertNotNull($entry->fresh()->deletion_notice_at);
        app(EntryRetention::class)->setLastSession($entry->fresh(), Carbon::parse('2028-12-20'), false);
        $this->travelTo('2029-01-10 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->assertNotNull($entry->fresh());
    }

    public function test_unfinished_forms_go_within_a_year_and_ordinary_forms_are_never_touched(): void
    {
        $this->travelTo('2027-01-01 09:00');
        $form = $this->privateForm();
        $empty = app(FormDesk::class)->start($form);
        $part = app(FormDesk::class)->start($form);
        app(FormDesk::class)->progress($part, ['health' => 'Made-up asthma'], 1);
        $ordinary = app(FormDesk::class)->start($this->makeForm(['delete_entries_after_months' => 1]));

        $this->travelTo('2028-01-01 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->assertNull($empty->fresh()); // nothing in it, so no notice
        $this->assertNotNull($part->fresh());
        $this->travelTo('2028-01-08 03:30');
        $this->artisan('forms:delete-old-entries');
        $this->assertNull($part->fresh());
        $this->assertNotNull($ordinary->fresh());
    }

    public function test_a_failed_deletion_is_recorded_told_and_leaves_the_entry(): void
    {
        $this->travelTo('2024-01-01 09:00');
        $admin = $this->admin();
        $entry = $this->finish($this->privateForm());
        $this->travelTo('2027-01-01 03:30');
        $this->artisan('forms:delete-old-entries');
        Entry::deleting(fn () => throw new \RuntimeException('Made-up fault'));
        $this->travelTo('2027-01-08 03:30');
        $this->artisan('forms:delete-old-entries')->assertFailed();

        $this->assertNotNull($entry->fresh());
        $this->assertFalse(EntryDeletion::sole()->ok);
        $this->assertStringContainsString('could not be deleted', json_encode($admin->notifications()->get()->pluck('data')));
    }

    public function test_the_admin_sets_the_session_date_on_the_persons_other_forms_and_deletes_by_hand(): void
    {
        $this->actingAs($this->admin());
        $entry = $this->finish($this->privateForm());
        $agreement = $this->finish($this->privateForm(['name' => 'Client agreement', 'delete_entries_after_months' => 36]), 'Sam@example.test');
        $other = $this->finish($this->privateForm(), 'kim@example.test');
        $day = today()->subDay()->toDateString();

        Livewire::test(ViewEntry::class, ['record' => $entry->id])->assertSee('Made-up asthma')->assertSee('No last session date is recorded')
            ->callAction('session', ['date' => $day, 'everywhere' => true])->assertHasNoActionErrors();
        $this->assertSame([$day, $day, null], [$entry->fresh()->last_session_on?->toDateString(), $agreement->fresh()->last_session_on?->toDateString(), $other->fresh()->last_session_on]);

        Livewire::test(ViewEntry::class, ['record' => $entry->id])
            ->callAction('hold', ['reason' => 'Made-up claim', 'until' => today()->addMonth()->toDateString()])->assertHasNoActionErrors()
            ->assertActionHidden('delete')->callAction('release');
        Livewire::test(ViewEntry::class, ['record' => $entry->id])->callAction('delete');
        $this->assertNull($entry->fresh());
        $this->assertSame(['admin', auth()->id()], [EntryDeletion::sole()->reason, EntryDeletion::sole()->user_id]);
    }

    public function test_ordinary_entries_have_no_delete_button(): void
    {
        $this->actingAs($this->admin());
        $entry = app(FormDesk::class)->start($this->makeForm());
        Livewire::test(ViewEntry::class, ['record' => $entry->id])->assertActionHidden('delete')->assertActionHidden('session')->assertDontSee('How long it is kept');
    }

    public function test_the_setting_needs_a_period_and_cannot_be_switched_off_once_used(): void
    {
        $this->actingAs($this->admin());
        $site = Site::create(['workspace_id' => Workspace::main()->id, 'name' => 'Example', 'domains' => 'example.com']);
        $form = $this->makeForm(['site_id' => $site->id]);
        Livewire::test(EditForm::class, ['record' => $form->id])->fillForm(['private_answers' => true])->call('save')->assertHasFormErrors(['delete_entries_after_months']);
        Livewire::test(EditForm::class, ['record' => $form->id])->fillForm(['private_answers' => true, 'delete_entries_after_months' => 24])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($form->fresh()->private_answers);

        app(FormDesk::class)->start($form->fresh());
        Livewire::test(EditForm::class, ['record' => $form->id])->assertFormFieldDisabled('private_answers')->fillForm(['private_answers' => false])->call('save');
        $this->assertTrue($form->fresh()->private_answers);
    }
}
