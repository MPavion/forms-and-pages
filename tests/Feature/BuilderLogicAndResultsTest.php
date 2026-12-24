<?php

namespace Tests\Feature;

use App\Filament\Resources\Forms\Pages\BuildForm;
use App\Models\Entry;
use App\Models\Form;
use App\Models\Setting;
use App\Models\Suppression;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Forms\EmailPreviews;
use App\Services\Forms\FormBuilder;
use App\Services\Forms\FormDesk;
use App\Services\Forms\FormSchema;
use App\Services\Forms\FormScoring;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Update 31: rules, results and "try it" in the builder, email previews, columns of choices, and "Save and finish later". */
class BuilderLogicAndResultsTest extends TestCase
{
    use RefreshDatabase;

    private const SCORING = ['totals' => [], 'show_score' => true, 'email' => true, 'results' => [
        ['total' => 'total', 'min' => 0, 'max' => 1, 'title' => 'Low', 'text' => 'You scored {score}. **Well done**, see [this page](https://example.com/a).'],
        ['total' => 'total', 'min' => 2, 'max' => 4, 'title' => 'High', 'text' => 'Be *kind* to yourself.'],
    ]];

    public function test_the_builder_saves_rules_and_results_together(): void
    {
        $form = $this->quiz();
        $this->actingAs($this->admin());
        $page = Livewire::test(BuildForm::class, ['record' => $form->id])->instance();
        $steps = $form->steps;
        $steps[0]['fields'][1]['visible_if'] = ['any' => [['field' => 'sleep', 'equals' => 'bad'], ['field' => 'sleep', 'not_equals' => 'good']]];

        $saved = $page->saveDraft(json_encode(['steps' => $steps, 'scoring' => self::SCORING]));

        $this->assertTrue($saved['ok'], implode(' ', $saved['problems']));
        $form->refresh();
        $this->assertSame($steps[0]['fields'][1]['visible_if'], $form->steps[0]['fields'][1]['visible_if']);
        $this->assertSame(['Low', 'High'], array_column($form->scoring['results'], 'title'));

        // The same results in another order are not a change waiting to be published.
        $form->publish();
        $form->refresh()->update(['scoring' => array_reverse($form->scoring, true)]);
        $this->assertFalse($form->fresh()->hasUnpublishedChanges());
        $form->refresh()->update(['scoring' => array_reverse($form->scoring, true)]);

        // Nothing changes when a form is opened and saved as it is, and results can be switched off.
        $before = $form->scoring;
        $this->assertTrue($page->saveDraft(json_encode(['steps' => $form->steps, 'scoring' => $form->scoring]))['ok']);
        $this->assertSame($before, $form->fresh()->scoring);
        $page->saveDraft(json_encode($form->steps)); // an older open tab sends the steps alone
        $this->assertSame($before, $form->fresh()->scoring);
        $page->saveDraft(json_encode(['steps' => $form->steps, 'scoring' => null]));
        $this->assertNull($form->fresh()->scoring);
    }

    public function test_results_that_would_be_lost_are_refused_in_plain_words(): void
    {
        $this->assertSame([], FormBuilder::scoringProblems(null));
        $this->assertSame([], FormBuilder::scoringProblems(self::SCORING));
        $problems = implode("\n", FormBuilder::scoringProblems(['totals' => [['key' => 'a', 'label' => 'A'], ['key' => 'a', 'label' => 'A again']], 'results' => [
            ['title' => '', 'min' => 0], ['title' => 'Backwards', 'total' => 'a', 'min' => 5, 'max' => 2], ['title' => 'No rule'], ['title' => 'Gone', 'total' => 'b', 'min' => 1],
        ]]));
        foreach (['same name (a)', 'Result 1 needs a title', 'Result 2 runs from 5 to 2', 'Result 3 needs to know when', 'Result 4 needs to know when'] as $text) {
            $this->assertStringContainsString($text, $problems);
        }
        $this->assertStringContainsString('at least one result', FormBuilder::scoringProblems(['totals' => [], 'results' => []])[0]);
    }

    public function test_try_it_gives_the_same_result_a_visitor_would_get_and_saves_nothing(): void
    {
        $form = $this->quiz();
        $draft = ['steps' => $form->steps, 'scoring' => self::SCORING];
        $out = FormBuilder::tryOut($draft, ['sleep' => 'bad', 'worry' => 'yes']);

        $this->assertTrue($out['ok']);
        $this->assertSame([3, 4], [$out['totals'][0]['score'], $out['totals'][0]['max']]);
        $this->assertSame('High', $out['results'][0]['title']);
        $this->assertStringContainsString('<em>kind</em>', $out['results'][0]['html']);
        $this->assertContains('worry', $out['visible']);
        $this->assertNotContains('worry', FormBuilder::tryOut($draft, ['sleep' => 'good'])['visible']);
        $this->assertSame(0, Entry::count());
        $this->assertFalse(FormBuilder::tryOut('nonsense', null)['ok']);
    }

    public function test_publishing_first_lists_what_is_worth_a_look(): void
    {
        $form = $this->quiz();
        $this->actingAs($this->admin());
        $page = Livewire::test(BuildForm::class, ['record' => $form->id])->instance();
        $scoring = self::SCORING;
        $scoring['results'][0]['text'] = 'MARTIN: put the link here';
        $scoring['results'][1]['min'] = 3; // leaves 2 with no result
        $steps = $form->steps;
        $steps[0]['fields'][1]['visible_if'] = ['field' => 'sleep', 'equals' => 'awful'];

        $checked = $page->checkDraft(json_encode(['steps' => $steps, 'scoring' => $scoring]));

        $this->assertTrue($checked['ok']);
        $all = implode("\n", $checked['warnings']);
        foreach (['note to you', 'no longer one of its choices', 'No result for "Total score" at 2.', 'email'] as $text) {
            $this->assertStringContainsString($text, $all);
        }
        $this->assertTrue($page->publishDraft(json_encode(['steps' => $steps, 'scoring' => $scoring]))['ok'], 'Warnings never stop publishing.');
    }

    public function test_long_drop_down_lists_can_be_saved(): void
    {
        $field = fn ($type, $n) => [['title' => 'A', 'fields' => [['key' => 'year', 'type' => $type, 'label' => 'Year of birth',
            'options' => array_map(fn ($i) => ['value' => "y{$i}", 'label' => "Year {$i}"], range(1, $n))]]]];
        $this->assertSame([], FormBuilder::problems($field('dropdown', 120)));
        $this->assertNotSame([], FormBuilder::problems($field('radio', 120)));
        $this->assertNotSame([], FormBuilder::problems($field('dropdown', 301)));

        foreach (glob(database_path('imports/*/*.json')) as $file) {
            $this->assertSame([], FormBuilder::problems(json_decode(file_get_contents($file), true)['steps']), basename($file));
        }
    }

    public function test_choices_sit_in_the_columns_chosen(): void
    {
        $steps = FormSchema::clean([['title' => 'A', 'fields' => [
            ['key' => 'a', 'type' => 'checkbox', 'label' => 'A', 'columns' => 9, 'columns_phone' => 2, 'options' => ['One', 'Two', 'Three', 'Four', 'Five']],
            ['key' => 'b', 'type' => 'radio', 'label' => 'B', 'options' => ['One', 'Two']],
            ['key' => 'c', 'type' => 'checkbox', 'label' => 'C', 'options' => ['One', 'Two']],
        ]]]);
        [$a, $b, $c] = $steps[0]['fields'];
        $this->assertSame([4, 2, 1, 1, 2, 1], [FormSchema::columnsOn($a, 'desktop'), FormSchema::columnsOn($a, 'phone'), FormSchema::columnsOn($b, 'desktop'),
            FormSchema::columnsOn($b, 'phone'), FormSchema::columnsOn($c, 'desktop'), FormSchema::columnsOn($c, 'phone')]);
        $this->assertSame(1, FormSchema::columnsOn(['options' => [['value' => 'yes']]] + $c, 'desktop'), 'A single tick box takes the full width.');
        $css = FormSchema::layoutCss($steps);
        $this->assertStringContainsString('[data-name="a"] .sd-selectbase--mobile{display:grid', $css);
        $this->assertStringNotContainsString('[data-name="c"]', $css);
    }

    public function test_the_email_preview_shows_the_very_wording_that_is_sent(): void
    {
        $form = $this->makeForm(['name' => 'Quote', 'headline' => 'Get a quote', 'notify_emails' => 'me@example.test', 'max_reminders' => 3]);
        $emails = collect(app(EmailPreviews::class)->for($form))->keyBy('name');

        $this->assertSame(['Thank you', 'Upload link', 'Reminder', 'Reminder about documents', 'Save and finish later', 'New entry, to you'], $emails->keys()->all());
        $this->assertStringStartsWith("Hi Jane,\n\nThanks, all done.", $emails['Thank you']['body']);
        $this->assertStringContainsString("Don't want these emails?", $emails['Reminder']['body']);
        $this->assertStringContainsString('jane@example.com', $emails['New entry, to you']['subject']);
        $this->assertFalse($emails['Save and finish later']['sent']);
        $this->assertSame(0, Entry::count());

        $this->mailOn();
        $entry = $this->entry($form, ['email' => 'a@example.test', 'answers' => ['first_name' => 'Jane', 'email' => 'a@example.test']]);
        $entry->update(['created_at' => now()]);
        app(FormDesk::class)->finishLater($entry, 'a@example.test');
        $sent = $this->sent()[0];
        $this->assertSame($emails['Save and finish later']['subject'], $sent->getSubject());
        $this->assertSame(str_replace(str_repeat('x', 40), $entry->token, $emails['Save and finish later']['body']), $sent->getTextBody());

        // Quizzes show their results; private forms never put answers in the owner's email.
        $quiz = $this->quiz();
        $quiz->update(['scoring' => ['email' => true] + self::SCORING, 'steps' => array_merge($quiz->steps, [['title' => 'You', 'fields' => [['key' => 'email', 'type' => 'email', 'label' => 'Email']]]])]);
        $results = app(EmailPreviews::class)->for($quiz->fresh())[0];
        $this->assertSame('Results', $results['name']);
        $this->assertStringNotContainsString('**', $results['body']);
        $quiz->update(['private_answers' => true]);
        $owner = collect(app(EmailPreviews::class)->for($quiz->fresh()))->last();
        $this->assertStringNotContainsString('Sleep', $owner['body']);

        $this->get(route('admin.forms.emails', $form))->assertRedirect();
        $other = User::create(['name' => 'Other', 'email' => 'o@example.test', 'password' => 'secret-password-1', 'is_admin' => true, 'workspace_id' => Workspace::create(['name' => 'Else'])->id]);
        $this->actingAs($other)->get(route('admin.forms.emails', $form))->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.forms.emails', $form))->assertOk()->assertSee('Nothing is sent')->assertSee('Thanks, all done.');
    }

    public function test_every_copied_form_has_an_email_preview(): void
    {
        foreach (glob(database_path('imports/*/*.json')) as $file) {
            $data = json_decode(file_get_contents($file), true);
            $form = Form::create(['name' => $data['name'], 'headline' => $data['headline'] ?? $data['name'], 'slug' => $data['slug'], 'steps' => $data['steps'], 'scoring' => $data['scoring'] ?? null]);
            $this->assertNotEmpty(app(EmailPreviews::class)->for($form->fresh()), basename($file));
        }
    }

    public function test_save_and_finish_later_emails_the_private_link(): void
    {
        $this->mailOn();
        $form = $this->makeForm();
        $entry = $this->entry($form);
        $url = "/f/{$form->slug}/{$entry->token}";
        $this->get($url)->assertDontSee('Where should we email your link?');
        $this->postJson("{$url}/later", ['email' => 'a@example.test'])->assertNotFound();

        $form->update(['save_later' => true]);
        $this->get($url)->assertSee('Save and finish later');
        $this->postJson("{$url}/later", ['email' => 'nope'])->assertStatus(422);
        $this->postJson("{$url}/later", ['email' => 'Ann@example.test', 'answers' => ['first_name' => 'Ann'], 'page' => 1])->assertOk();

        $entry->refresh();
        $this->assertSame('Ann', $entry->answers['first_name']);
        $this->assertNull($entry->email, 'The address is not kept, so it never gets reminders.');
        $this->assertCount(1, $this->sent());
        $this->assertSame('ann@example.test', $this->sent()[0]->getTo()[0]->getAddress());
        $this->assertStringContainsString($entry->token, $this->sent()[0]->getTextBody());

        // Bots get nothing, suppressed addresses are left alone, and one form can't be used to pester anyone.
        $this->postJson("{$url}/later", ['email' => 'b@example.test', 'website_hp' => 'x'])->assertOk();
        $this->assertCount(1, $this->sent());
        for ($i = 0; $i < 5; $i++) {
            app(FormDesk::class)->finishLater($entry->fresh(), 'a@example.test');
        }
        $this->assertCount(FormDesk::MAX_LATER_EMAILS, $this->sent());
        $done = $this->entry($form, ['status' => 'completed', 'completed_at' => now()]);
        $this->postJson("/f/{$form->slug}/{$done->token}/later", ['email' => 'a@example.test'])->assertNotFound();
    }

    public function test_suppressed_addresses_never_get_the_finish_later_email(): void
    {
        $this->mailOn();
        $form = $this->makeForm(['save_later' => true]);
        Suppression::add($form->workspace_id, 'stop@example.test', 'manual');
        $this->assertStringContainsString("can't email", app(FormDesk::class)->finishLater($this->entry($form), 'stop@example.test'));
        $this->assertCount(0, $this->sent());
    }

    public function test_result_emails_are_plain_text(): void
    {
        $this->assertSame('See this (https://example.com/a_b) and be bold, 2 * 3 * 4.', FormSchema::plainText('See [this](https://example.com/a_b) and be **bold**, 2 * 3 * 4.'));
        $this->assertStringNotContainsString('<script', FormScoring::html('<script>x</script> [x](javascript:alert(1))'));
        $this->assertStringNotContainsString('javascript:', FormScoring::html('[x](javascript:alert(1))'));
    }

    private function mailOn(): void
    {
        Setting::put('resend_api_key', 're_test');
    }

    private function sent(): array
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage())->values()->all();
    }

    private function entry(Form $form, array $with = []): Entry
    {
        return Entry::create($with + ['form_id' => $form->id, 'workspace_id' => $form->workspace_id, 'status' => 'started', 'form_version_id' => $form->currentVersion?->id])->fresh();
    }

    private function quiz(): Form
    {
        return $this->makeForm(['name' => 'Quiz', 'headline' => 'Quiz', 'steps' => [['title' => 'Questions', 'fields' => [
            ['key' => 'sleep', 'type' => 'radio', 'label' => 'Sleep', 'options' => [['value' => 'good', 'label' => 'Good', 'score' => 0], ['value' => 'bad', 'label' => 'Bad', 'score' => 2]]],
            ['key' => 'worry', 'type' => 'radio', 'label' => 'Worry', 'visible_if' => ['field' => 'sleep', 'equals' => 'bad'],
                'options' => [['value' => 'yes', 'label' => 'Yes', 'score' => 1], ['value' => 'lots', 'label' => 'Lots', 'score' => 2]]],
        ]]]]);
    }
}
