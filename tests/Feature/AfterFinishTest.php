<?php

namespace Tests\Feature;

use App\Jobs\SendEntryToSheet;
use App\Models\Entry;
use App\Services\Forms\FormDesk;
use App\Support\PublicUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** When a form is finished: a page to go to, an email to the owner, a Google Sheet row (2026-12-18). */
class AfterFinishTest extends TestCase
{
    use RefreshDatabase;

    private const SHEET = 'https://script.google.com/macros/s/AKfycbx1234567890abcdef/exec';

    protected function tearDown(): void
    {
        PublicUrl::$resolver = null;
        parent::tearDown();
    }

    private function finish($form): Entry
    {
        $entry = app(FormDesk::class)->start($form);
        app(FormDesk::class)->complete($entry, ['first_name' => 'Sam', 'email' => 'sam@example.com', 'consent' => ['yes']]);

        return $entry->fresh();
    }

    public function test_the_page_to_go_to_reaches_the_form_only_when_secure(): void
    {
        $form = $this->makeForm(['redirect_url' => 'https://martinpavion.com/thank-you']);
        $this->assertSame('https://martinpavion.com/thank-you', $form->redirectTo());
        $this->followingRedirects()->get('/f/'.$form->slug)->assertOk()->assertSee('"redirect":"https://martinpavion.com/thank-you"', false);

        $form->update(['redirect_url' => 'javascript:alert(1)']);
        $this->assertNull($form->fresh()->redirectTo());
        $this->get('/f/'.$form->slug.'/embed.js')->assertOk()->assertSee('e.data.redirect', false);
    }

    public function test_the_owner_is_emailed_each_entry_with_reply_to_the_person(): void
    {
        Queue::fake();
        $form = $this->makeForm(['notify_emails' => 'martin@example.com, not-an-email; team@example.com']);
        $this->assertSame(['martin@example.com', 'team@example.com'], $form->notifyEmails());
        $this->finish($form);

        $owner = collect(app('mailer')->getSymfonyTransport()->messages())
            ->map(fn ($m) => $m->getOriginalMessage())
            ->filter(fn ($m) => str_starts_with($m->getSubject(), 'New entry: Quote'));
        $this->assertCount(2, $owner);
        $first = $owner->first();
        $this->assertSame('sam@example.com', $first->getReplyTo()[0]->getAddress());
        $this->assertStringContainsString('First name: Sam', $first->getTextBody());
        $this->assertStringContainsString('/admin/entries/', $first->getTextBody());
    }

    public function test_a_finished_entry_becomes_a_sheet_row(): void
    {
        Queue::fake();
        $form = $this->makeForm(['sheet_url' => self::SHEET]);
        $entry = $this->finish($form);
        Queue::assertPushed(SendEntryToSheet::class);

        PublicUrl::$resolver = fn () => ['142.250.180.14'];
        Http::fake(['*' => Http::response('', 302, ['Location' => 'https://script.googleusercontent.com/echo'])]);
        (new SendEntryToSheet($entry->id))->handle();

        Http::assertSent(function (Request $r) {
            $row = json_decode($r->body(), true);

            return $r->url() === self::SHEET && $row['First name'] === 'Sam' && $row['Email'] === 'sam@example.com'
                && $row['Agreement'] === 'I agree to be contacted about my quote.' && isset($row['Submitted']);
        });
        $this->assertNotNull($entry->fresh()->sheet_sent_at);
    }

    public function test_other_sheet_addresses_are_ignored(): void
    {
        Queue::fake();
        $this->finish($this->makeForm(['sheet_url' => 'https://evil.example.com/exec']));
        Queue::assertNotPushed(SendEntryToSheet::class);
    }
}
