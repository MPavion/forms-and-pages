<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Setting;
use App\Services\Forms\FormDesk;
use App\Services\Forms\FormSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Cloudflare Turnstile and the answer checks on questions (2026-12-18). */
class CaptchaAndChecksTest extends TestCase
{
    use RefreshDatabase;

    private function answers(): array
    {
        return ['first_name' => 'Sam', 'email' => 'sam@example.com', 'consent' => ['yes']];
    }

    public function test_without_keys_forms_work_as_before(): void
    {
        Queue::fake();
        $form = $this->makeForm();
        $this->followingRedirects()->get('/f/'.$form->slug)->assertOk()->assertSee('"captcha":null', false);
        $entry = Entry::sole();
        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => $this->answers()])->assertOk();
    }

    public function test_turnstile_is_checked_with_cloudflare_when_keys_are_set(): void
    {
        Queue::fake();
        Setting::put('turnstile_site_key', '0x4AAAAAAAsite');
        Setting::put('turnstile_secret', '0x4AAAAAAAsecret');
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
        $form = $this->makeForm();
        $this->followingRedirects()->get('/f/'.$form->slug)->assertOk()->assertSee('0x4AAAAAAAsite')->assertDontSee('0x4AAAAAAAsecret');
        $url = route('forms.complete', [$form->slug, Entry::sole()->token]);

        $this->postJson($url, ['answers' => $this->answers()])->assertStatus(422)->assertJsonStructure(['captcha']); // no token at all
        $this->postJson($url, ['answers' => $this->answers(), 'captcha' => 'bad'])->assertStatus(422);
        $this->postJson($url, ['answers' => $this->answers(), 'captcha' => 'good'])->assertOk();
        Http::assertSent(fn (Request $r) => $r['secret'] === '0x4AAAAAAAsecret' && $r['response'] === 'good');
    }

    public function test_a_form_can_switch_the_check_off(): void
    {
        Queue::fake();
        Setting::put('turnstile_site_key', '0x4AAAAAAAsite');
        Setting::put('turnstile_secret', '0x4AAAAAAAsecret');
        Http::fake();
        $form = $this->makeForm(['captcha' => false]);
        $this->get('/f/'.$form->slug);
        $this->postJson(route('forms.complete', [$form->slug, Entry::sole()->token]), ['answers' => $this->answers()])->assertOk();
        Http::assertNothingSent();
    }

    public function test_answer_checks_are_kept_and_enforced(): void
    {
        $steps = FormSchema::clean([['title' => 'S', 'fields' => [
            ['key' => 'email', 'type' => 'email', 'label' => 'Email'],
            ['key' => 'email2', 'type' => 'email', 'label' => 'Confirm email', 'same_as' => 'email', 'error' => 'The emails must match.'],
            ['key' => 'bio', 'type' => 'textarea', 'label' => 'About you', 'min_length' => 10, 'max_length' => 20],
            ['key' => 'age', 'type' => 'number', 'label' => 'Age', 'min' => 18, 'max' => 120, 'whole' => true],
            ['key' => 'born', 'type' => 'date', 'label' => 'Born', 'max_date' => 'today'],
            ['key' => 'pick', 'type' => 'checkbox', 'label' => 'Pick', 'max_choices' => 2, 'options' => ['a', 'b', 'c']],
            ['key' => 'later', 'type' => 'text', 'label' => 'Later', 'same_as' => 'nowhere'],
        ]]]);
        $fields = collect($steps[0]['fields'])->keyBy('key');
        $this->assertSame('email', $fields['email2']['same_as']);
        $this->assertArrayNotHasKey('same_as', $fields['later']);
        $this->assertSame(['min_length' => 10, 'max_length' => 20], array_intersect_key($fields['bio'], ['min_length' => 1, 'max_length' => 1]));

        $survey = collect(FormSchema::toSurvey($steps)['pages'][0]['elements'])->keyBy('name');
        $this->assertSame(2, $survey['pick']['maxSelectedChoices']);
        $this->assertSame(now('Europe/London')->toDateString(), $survey['born']['max']);
        $this->assertCount(2, $survey['email2']['validators']); // the email format check and the match

        $form = $this->makeForm(['steps' => $steps]);
        $entry = app(FormDesk::class)->start($form);
        $errors = app(FormDesk::class)->complete($entry, ['email' => 'a@example.com', 'email2' => 'b@example.com', 'bio' => 'short',
            'age' => '12.5', 'born' => now()->addYear()->toDateString(), 'pick' => ['a', 'b', 'c']]);
        $this->assertSame('The emails must match.', $errors['email2']);
        $this->assertSame('Please use between 10 and 20 characters.', $errors['bio']);
        $this->assertSame('Please enter a number from 18 to 120.', $errors['age']);
        $this->assertSame('Please choose today or an earlier date.', $errors['born']);
        $this->assertSame('Please choose no more than 2.', $errors['pick']);

        $errors = app(FormDesk::class)->complete($entry, ['email' => 'a@example.com', 'email2' => 'A@example.com ', 'bio' => 'Just right here',
            'age' => '40', 'born' => '1980-05-01', 'pick' => ['a', 'zzz']]);
        $this->assertSame(['pick' => 'Please choose from the options.'], $errors);
    }
}
