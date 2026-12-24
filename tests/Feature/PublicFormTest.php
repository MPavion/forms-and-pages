<?php

namespace Tests\Feature;

use App\Jobs\SendFormWebhook;
use App\Models\Entry;
use App\Models\Suppression;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PublicFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_link_starts_a_private_copy_and_keeps_tracking_details(): void
    {
        $form = $this->makeForm();

        $res = $this->get("/f/{$form->slug}?utm_source=google&utm_campaign=winter");

        $entry = Entry::sole();
        $res->assertRedirect(route('forms.show', [$form->slug, $entry->token]));
        $this->assertSame('google', $entry->meta['utm_source']);
        $this->assertSame($form->published_version_id, $entry->form_version_id);

        $this->get(route('forms.show', [$form->slug, $entry->token]))->assertOk()->assertSee('Get a quote');
        $this->assertSame('opened', $entry->fresh()->status);
    }

    public function test_unpublished_or_switched_off_forms_are_not_shown(): void
    {
        $form = $this->makeForm();
        $form->update(['active' => false]);
        $this->get("/f/{$form->slug}")->assertNotFound();
    }

    public function test_saving_captures_the_email_as_soon_as_it_is_typed(): void
    {
        $form = $this->makeForm();
        $this->get("/f/{$form->slug}");
        $entry = Entry::sole();

        $this->postJson(route('forms.save', [$form->slug, $entry->token]), ['answers' => ['first_name' => 'Sam', 'email' => 'Sam@Example.com'], 'page' => 1])
            ->assertOk();

        $entry->refresh();
        $this->assertSame('started', $entry->status);
        $this->assertSame('sam@example.com', $entry->email);
        $this->assertSame(1, $entry->page_reached);
    }

    public function test_bots_filling_the_hidden_box_are_ignored(): void
    {
        $form = $this->makeForm();
        $this->get("/f/{$form->slug}");
        $entry = Entry::sole();

        $this->postJson(route('forms.save', [$form->slug, $entry->token]), ['answers' => ['email' => 'bot@example.com'], 'website_hp' => 'x'])->assertOk();
        $this->assertNull($entry->fresh()->email);
    }

    public function test_completing_checks_answers_keeps_the_agreement_and_sends_the_webhook(): void
    {
        Queue::fake();
        Mail::fake();
        $form = $this->makeForm(['webhook_url' => 'https://93.184.215.14/hook']);
        $this->get("/f/{$form->slug}");
        $entry = Entry::sole();
        $url = route('forms.complete', [$form->slug, $entry->token]);

        $this->postJson($url, ['answers' => ['first_name' => 'Sam', 'email' => 'not-an-email']])
            ->assertStatus(422)->assertJsonPath('errors.email', 'Please enter a valid email address.');

        $this->postJson($url, ['answers' => ['first_name' => 'Sam', 'email' => 'sam@example.com', 'consent' => ['yes'], 'sneaky' => 'x']])
            ->assertOk()->assertJsonPath('message', 'Thanks, all done.');

        $entry->refresh();
        // No bill was uploaded, so they are asked for it by email.
        $this->assertSame('awaiting_documents', $entry->status);
        $this->assertArrayNotHasKey('sneaky', $entry->answers);
        $this->assertSame('I agree to be contacted about my quote.', $entry->consentText());
        $this->assertNotNull($entry->upload_link_sent_at);
        Queue::assertPushed(SendFormWebhook::class);
    }

    public function test_unsubscribe_needs_a_button_press_and_adds_to_the_do_not_email_list(): void
    {
        $form = $this->makeForm();
        $this->get("/f/{$form->slug}");
        $entry = Entry::sole();
        $entry->update(['email' => 'sam@example.com']);
        $url = route('forms.unsubscribe', [$form->slug, $entry->token]);

        $this->get($url)->assertOk();
        $this->assertNull($entry->fresh()->unsubscribed_at);

        $this->post($url)->assertOk();
        $this->assertNotNull($entry->fresh()->unsubscribed_at);
        $this->assertTrue(Suppression::where('email', 'sam@example.com')->exists());
    }

    public function test_embedding_is_limited_to_the_allowed_sites(): void
    {
        $form = $this->makeForm(['embed_sites' => "https://cutmyutilitybills.com\nwww.example.org"]);
        $this->get("/f/{$form->slug}");
        $entry = Entry::sole();

        $csp = $this->get(route('forms.show', [$form->slug, $entry->token]))->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('frame-ancestors', $csp);
        $this->assertStringContainsString('https://cutmyutilitybills.com', $csp);
        $this->assertStringNotContainsString('evil.example', $csp);

        $this->get("/f/{$form->slug}/embed.js")->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=utf-8');
    }

    public function test_unknown_forms_and_links_go_to_the_old_system_when_set(): void
    {
        $form = $this->makeForm();
        config(['forms.legacy_url' => 'https://old.example.com']);

        $this->get('/f/some-old-form?x=1')->assertRedirect('https://old.example.com/f/some-old-form?x=1');
        $token = str_repeat('a', 40);
        $this->get("/f/{$form->slug}/{$token}")->assertRedirect("https://old.example.com/f/{$form->slug}/{$token}");

        config(['forms.legacy_url' => null]);
        $this->get('/f/some-old-form')->assertNotFound();
    }

    public function test_home_page_and_privacy_page_load(): void
    {
        $form = $this->makeForm();
        $this->get('/')->assertOk()->assertSee('Forms and Pages');
        $this->get("/f/{$form->slug}/privacy")->assertOk();
    }

    public function test_saving_while_answering_never_uses_up_the_tries_for_finishing(): void
    {
        $form = $this->makeForm();
        $entry = Entry::create(['form_id' => $form->id, 'token' => str_repeat('q', 40), 'status' => 'started']);
        for ($i = 0; $i < 25; $i++) { // a quick quiz saves after every answer
            $this->postJson("/f/{$form->slug}/{$entry->token}/save", ['answers' => ['first_name' => "Sam {$i}"], 'page' => 0])->assertOk();
        }
        $this->postJson("/f/{$form->slug}/{$entry->token}/complete", ['answers' => ['first_name' => 'Sam', 'email' => 'sam@example.com', 'consent' => ['yes']]])->assertOk();
        $this->assertContains($entry->fresh()->status, ['completed', 'awaiting_documents']);

        // Finishing keeps its own limit.
        for ($i = 0; $i < 10; $i++) {
            $last = $this->postJson("/f/{$form->slug}/{$entry->token}/complete", ['answers' => []]);
        }
        $last->assertStatus(429);
    }
}
