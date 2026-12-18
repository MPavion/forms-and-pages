<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Form;
use App\Models\RememberedPerson;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RememberMeTest extends TestCase
{
    use RefreshDatabase;

    private function newEntry(Form $form): Entry
    {
        $this->get("/f/{$form->slug}");

        return Entry::latest('id')->first();
    }

    private function finish(Form $form, Entry $entry, array $answers, array $extra = [])
    {
        return $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => $answers + ['consent' => ['yes']]] + $extra);
    }

    private function rememberSam(Form $form): string
    {
        $entry = $this->newEntry($form);
        $key = $this->finish($form, $entry, ['first_name' => 'Sam', 'email' => 'Sam@Example.com'], ['remember' => true])
            ->assertOk()->json('remember');
        $this->assertIsString($key);

        return $key;
    }

    public function test_ticking_remember_me_keeps_a_hashed_key_with_their_name_and_email(): void
    {
        $form = $this->makeForm(['remember_me' => true]);

        $key = $this->rememberSam($form);

        $person = RememberedPerson::sole();
        $this->assertSame('sam@example.com', $person->email);
        $this->assertSame('Sam', $person->first_name);
        $this->assertSame(hash('sha256', $key), $person->key_hash);
        $this->assertNotSame($key, $person->key_hash);
        $this->assertTrue($person->expires_at->isAfter(now()->addMonths(11)));
    }

    public function test_nothing_is_remembered_without_the_tick_or_when_the_form_does_not_offer_it(): void
    {
        $form = $this->makeForm(['remember_me' => true]);
        $this->finish($form, $this->newEntry($form), ['first_name' => 'Sam', 'email' => 'sam@example.com'])->assertOk()->assertJsonPath('remember', null);

        $off = $this->makeForm();
        $this->finish($off, $this->newEntry($off), ['first_name' => 'Sam', 'email' => 'sam@example.com'], ['remember' => true])->assertOk()->assertJsonPath('remember', null);

        $this->assertSame(0, RememberedPerson::count());
    }

    public function test_the_next_form_fills_in_their_details_and_needs_no_email_from_the_page(): void
    {
        $form = $this->makeForm(['remember_me' => true]);
        $key = $this->rememberSam($form);
        $other = $this->makeForm(['remember_me' => true, 'name' => 'Second']);
        $entry = $this->newEntry($other);

        $this->postJson(route('forms.recall', [$other->slug, $entry->token]), ['key' => $key])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('name', 'Sam')
            ->assertJsonPath('values.email', 'sam@example.com')->assertJsonPath('values.first_name', 'Sam');
        $this->assertSame('sam@example.com', $entry->fresh()->email);

        // The page hides the remembered questions; the server fills them from what it remembers, whatever the browser sends.
        $this->finish($other, $entry, ['email' => 'someone@else.com'])->assertOk()->assertJsonPath('remember', null);
        $done = $entry->fresh();
        $this->assertNotNull($done->completed_at);
        $this->assertSame('sam@example.com', $done->email);
        $this->assertSame('Sam', $done->answers['first_name']);
        $this->assertSame(RememberedPerson::sole()->id, $done->meta['remembered_id']);
    }

    public function test_a_reloaded_page_keeps_the_details_hidden(): void
    {
        $form = $this->makeForm(['remember_me' => true]);
        $key = $this->rememberSam($form);
        $entry = $this->newEntry($form);
        $this->postJson(route('forms.recall', [$form->slug, $entry->token]), ['key' => $key])->assertJsonPath('ok', true);

        $this->get(route('forms.show', [$form->slug, $entry->token]))->assertOk()
            ->assertSee('"recalled":{"name":"Sam"', false)->assertSee('Not you?');
    }

    public function test_wrong_forgotten_expired_or_other_workspace_keys_do_nothing(): void
    {
        $form = $this->makeForm(['remember_me' => true]);
        $key = $this->rememberSam($form);
        $entry = $this->newEntry($form);
        $url = route('forms.recall', [$form->slug, $entry->token]);

        $this->postJson($url, ['key' => str_repeat('a', 48)])->assertJsonPath('ok', false);
        $this->postJson($url, ['key' => '../../etc'])->assertJsonPath('ok', false);

        RememberedPerson::sole()->update(['expires_at' => now()->subDay()]);
        $this->postJson($url, ['key' => $key])->assertJsonPath('ok', false);

        RememberedPerson::sole()->update(['expires_at' => now()->addMonth(), 'workspace_id' => Workspace::create(['name' => 'Someone else'])->id]);
        $this->postJson($url, ['key' => $key])->assertJsonPath('ok', false);
        $this->assertNull($entry->fresh()->email);
    }

    public function test_recall_is_refused_when_the_form_does_not_offer_it(): void
    {
        $form = $this->makeForm(['remember_me' => true]);
        $key = $this->rememberSam($form);
        $off = $this->makeForm();
        $entry = $this->newEntry($off);

        $this->postJson(route('forms.recall', [$off->slug, $entry->token]), ['key' => $key])->assertJsonPath('ok', false);
        $this->get(route('forms.show', [$off->slug, $entry->token]))->assertSee('"remember":null', false);
    }

    public function test_not_you_forgets_the_key_and_takes_the_details_off_the_entry(): void
    {
        $form = $this->makeForm(['remember_me' => true]);
        $key = $this->rememberSam($form);
        $entry = $this->newEntry($form);
        $this->postJson(route('forms.recall', [$form->slug, $entry->token]), ['key' => $key]);
        $this->postJson(route('forms.save', [$form->slug, $entry->token]), ['answers' => ['first_name' => 'Sam', 'email' => 'sam@example.com'], 'page' => 1]);

        $this->postJson(route('forms.forget', [$form->slug, $entry->token]), ['key' => $key])->assertOk();

        $fresh = $entry->fresh();
        $this->assertNull($fresh->email);
        $this->assertArrayNotHasKey('remembered_id', $fresh->meta ?? []);
        $this->assertArrayNotHasKey('email', $fresh->prefill ?? []);
        $this->assertArrayNotHasKey('email', $fresh->answers ?? []); // so no reminder goes to the remembered address
        $this->postJson(route('forms.save', [$form->slug, $entry->token]), ['answers' => [], 'page' => 1]);
        $this->assertNull($entry->fresh()->email);
        $this->assertNotNull(RememberedPerson::sole()->forgotten_at);
        $this->postJson(route('forms.recall', [$form->slug, $entry->token]), ['key' => $key])->assertJsonPath('ok', false);
    }

    public function test_links_that_already_carry_an_email_do_not_offer_it(): void
    {
        $form = $this->makeForm(['remember_me' => true]);
        $this->get("/f/{$form->slug}?email=jo@example.com");
        $entry = Entry::sole();
        $entry->update(['prefill' => ['email' => 'jo@example.com']]);

        $this->get(route('forms.show', [$form->slug, $entry->token]))->assertSee('"remember":null', false);
    }

    public function test_old_and_forgotten_details_are_tidied_away(): void
    {
        $form = $this->makeForm(['remember_me' => true]);
        $this->rememberSam($form);
        $this->rememberSam($form);
        $this->rememberSam($form);
        [$a, $b] = RememberedPerson::orderBy('id')->take(2)->get();
        $a->update(['expires_at' => now()->subDay()]);
        $b->forget();

        $this->artisan('forms:tidy-remembered')->assertSuccessful();

        $this->assertSame(1, RememberedPerson::count());
    }

    public function test_the_privacy_notice_explains_it(): void
    {
        $form = $this->makeForm(['remember_me' => true]);

        $this->get(route('forms.privacy', $form->slug))->assertOk()->assertSee('If you tick "Remember me"', false);
    }
}
