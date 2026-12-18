<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Form;
use App\Services\Forms\FormDesk;
use App\Services\Forms\FormMailer;
use App\Services\Forms\FormSchema;
use App\Services\Forms\FormScoring;
use App\Services\Forms\FormTemplates;
use App\Services\Forms\FormWebhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class QuizzesAndQuestionTypesTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{to: string, subject: string, body: string}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $sent = &$this->sent;
        $this->app->instance(FormMailer::class, new class($sent) extends FormMailer
        {
            public function __construct(private array &$log) {}

            public function send(Entry $entry, string $to, string $subject, string $body, bool $withUnsubscribe = false, array $attachments = [], ?string $replyTo = null): bool
            {
                $this->log[] = compact('to', 'subject', 'body');

                return true;
            }
        });
    }

    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** A two-total quiz like the ADHD self-assessment: a grid for one total, a radio for the other, plus a count of "often" answers. */
    private function quiz(array $extra = []): Form
    {
        $scale = [['value' => 'never', 'label' => 'Never', 'score' => 0], ['value' => 'often', 'label' => 'Often', 'score' => 2, 'scores' => ['often_count' => 1]],
            ['value' => 'very_often', 'label' => 'Very often', 'score' => 3, 'scores' => ['often_count' => 1]]];
        $form = Form::create($extra + [
            'name' => 'Quiz', 'headline' => 'Your reflection', 'thank_you' => 'Thanks for taking part.',
            'steps' => FormSchema::clean([
                ['title' => 'Attention', 'fields' => [
                    ['key' => 'attention', 'type' => 'grid', 'label' => 'How often…', 'required' => true, 'score_group' => 'inattention', 'options' => $scale,
                        'rows' => [['value' => 'focus', 'label' => 'Losing focus'], ['value' => 'forget', 'label' => 'Forgetting things']]],
                ]],
                ['title' => 'Energy', 'fields' => [
                    ['key' => 'fidget', 'type' => 'radio', 'label' => 'Fidgeting', 'required' => true, 'score_group' => 'hyperactivity', 'options' => $scale],
                    ['key' => 'first_name', 'type' => 'text', 'label' => 'First name', 'prefill' => 'first_name'],
                    ['key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                ]],
            ]),
            'scoring' => FormScoring::clean([
                'totals' => [['key' => 'inattention', 'label' => 'Inattention'], ['key' => 'hyperactivity', 'label' => 'Hyperactivity'], ['key' => 'often_count', 'label' => 'Marked often']],
                'results' => [
                    ['total' => 'inattention', 'min' => 0, 'max' => 3, 'title' => 'Few signs of inattention', 'text' => 'You scored {score} of {max}.'],
                    ['total' => 'inattention', 'min' => 4, 'max' => 6, 'title' => 'Many signs of inattention', 'text' => "You scored {score} of {max}.\n\nOften: {score:often_count}."],
                    ['total' => 'hyperactivity', 'min' => 0, 'max' => 3, 'title' => 'Hyperactivity result', 'text' => ''],
                ],
                'email' => true,
            ]),
        ]);
        $form->publish();

        return $form->fresh();
    }

    public function test_new_question_types_are_kept_and_turned_into_the_right_survey_questions(): void
    {
        $steps = FormSchema::clean([['title' => 'All', 'fields' => [
            ['key' => 'colour', 'type' => 'dropdown', 'label' => 'Colour', 'options' => ['Red', 'Blue']],
            ['key' => 'calm', 'type' => 'slider', 'label' => 'How calm?', 'min' => 0, 'max' => 10, 'min_label' => 'Not at all', 'max_label' => 'Completely'],
            ['key' => 'stars', 'type' => 'rating', 'label' => 'Rate us', 'max' => 99, 'scored' => true],
            ['key' => 'week', 'type' => 'grid', 'label' => 'Your week', 'options' => ['Yes', 'No'], 'rows' => ['Monday', 'Tuesday']],
            ['key' => 'sign', 'type' => 'signature', 'label' => 'Signature', 'required' => true],
            ['key' => 'tel', 'type' => 'phone', 'label' => 'Phone'],
            ['key' => 'bad', 'type' => 'grid', 'label' => 'No rows', 'options' => ['A']],
        ]]]);
        $fields = collect($steps[0]['fields'])->keyBy('key');

        $this->assertSame(['colour', 'calm', 'stars', 'week', 'sign', 'tel'], $fields->keys()->all(), 'A grid with no rows is dropped.');
        $this->assertSame(10, $fields['stars']['max'], 'Ratings go up to 10 at most.');
        $this->assertSame('monday', $fields['week']['rows'][0]['value']);

        $types = collect(FormSchema::toSurvey($steps)['pages'][0]['elements'])->pluck('type', 'name')->all();
        $this->assertSame(['colour' => 'dropdown', 'calm' => 'slider', 'stars' => 'rating', 'week' => 'matrix', 'sign' => 'signaturepad', 'tel' => 'text'], $types);
        $calm = collect(FormSchema::toSurvey($steps)['pages'][0]['elements'])->firstWhere('name', 'calm');
        $this->assertSame('0 = Not at all, 10 = Completely', $calm['description']);
    }

    public function test_show_if_rules_can_combine_several_answers_the_same_way_on_the_server_and_in_the_browser(): void
    {
        $steps = FormSchema::clean([['title' => 'A', 'fields' => [
            ['key' => 'age', 'type' => 'number', 'label' => 'Age'],
            ['key' => 'service', 'type' => 'radio', 'label' => 'Service', 'options' => ['Coaching', 'Hypnosis']],
            ['key' => 'later', 'type' => 'text', 'label' => 'Refers to a later question', 'visible_if' => ['field' => 'notes', 'equals' => 'x']],
            ['key' => 'health', 'type' => 'textarea', 'label' => 'Health', 'visible_if' => ['all' => [
                ['field' => 'service', 'equals' => 'hypnosis'], ['field' => 'age', 'at_least' => 18]]]],
            ['key' => 'other', 'type' => 'text', 'label' => 'Other', 'visible_if' => ['any' => [
                ['field' => 'service', 'not_equals' => 'hypnosis'], ['field' => 'age', 'at_most' => 17]]]],
            ['key' => 'notes', 'type' => 'text', 'label' => 'Notes'],
        ]]]);
        $f = collect($steps[0]['fields'])->keyBy('key');

        $this->assertArrayNotHasKey('visible_if', $f['later'], 'A rule can only look at earlier questions.');
        $this->assertTrue(FormSchema::visible($f['health'], ['service' => 'hypnosis', 'age' => '40']));
        $this->assertFalse(FormSchema::visible($f['health'], ['service' => 'hypnosis', 'age' => '16']));
        $this->assertTrue(FormSchema::visible($f['other'], ['service' => 'hypnosis', 'age' => '16']));
        $this->assertFalse(FormSchema::visible($f['other'], ['service' => 'hypnosis', 'age' => '40']));
        $this->assertSame("({service} = 'hypnosis') and ({age} >= 18)", FormSchema::expression($f['health']['visible_if']));
        $this->assertSame("({service} != 'hypnosis') or ({age} <= 17)", FormSchema::expression($f['other']['visible_if']));
    }

    public function test_the_server_checks_the_new_question_types(): void
    {
        $form = Form::create(['name' => 'Intake', 'headline' => 'Intake', 'steps' => FormSchema::clean([['title' => 'A', 'fields' => [
            ['key' => 'service', 'type' => 'dropdown', 'label' => 'Service', 'required' => true, 'options' => ['Coaching', 'Hypnosis']],
            ['key' => 'calm', 'type' => 'slider', 'label' => 'Calm', 'min' => 1, 'max' => 10],
            ['key' => 'week', 'type' => 'grid', 'label' => 'Week', 'required' => true, 'options' => ['Yes', 'No'], 'rows' => ['Monday', 'Tuesday']],
            ['key' => 'sign', 'type' => 'signature', 'label' => 'Signature', 'required' => true],
            ['key' => 'tel', 'type' => 'phone', 'label' => 'Phone', 'required' => true],
            ['key' => 'email', 'type' => 'email', 'label' => 'Email'],
        ]]])]);
        $form->publish();
        $this->get("/f/{$form->slug}");
        $entry = Entry::sole();
        $url = route('forms.complete', [$form->slug, $entry->token]);

        $this->postJson($url, ['answers' => ['service' => 'astrology', 'calm' => '11', 'week' => ['monday' => 'yes', 'sunday' => 'no'],
            'sign' => '<svg onload=alert(1)>', 'tel' => '12']])
            ->assertStatus(422)
            ->assertJsonPath('errors.service', 'Please choose one of the options.')
            ->assertJsonPath('errors.calm', 'Please choose a number from 1 to 10.')
            ->assertJsonPath('errors.week', 'Please answer every row.')
            ->assertJsonPath('errors.sign', 'Please fill this in.')
            ->assertJsonPath('errors.tel', 'Please enter a phone number, with the country code if outside the UK.');

        $this->postJson($url, ['answers' => ['service' => 'hypnosis', 'calm' => '7', 'week' => ['monday' => 'yes', 'tuesday' => 'no'],
            'sign' => self::SIGNATURE, 'tel' => '0033 6 12 34 56 78']])->assertOk();

        $entry->refresh();
        $this->assertSame('completed', $entry->status);
        $this->assertSame('+33612345678', $entry->answers['tel']);
        $this->assertSame(['monday' => 'yes', 'tuesday' => 'no'], $entry->answers['week']);
        $this->assertSame(self::SIGNATURE, $entry->answers['sign']);
        $this->assertNull($entry->scores, 'An unscored form has no results.');
        $this->assertSame('Monday: Yes; Tuesday: No', app(FormDesk::class)->display($entry->fields()[2], $entry->answers['week'], $entry));
    }

    public function test_a_quiz_scores_each_total_shows_the_results_and_emails_them_with_the_private_link(): void
    {
        $form = $this->quiz(['webhook_url' => 'https://93.184.215.14/hook']);
        $this->get("/f/{$form->slug}");
        $entry = Entry::sole();

        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => [
            'attention' => ['focus' => 'very_often', 'forget' => 'often'], 'fidget' => 'never', 'first_name' => 'Sam', 'email' => 'sam@example.com',
        ]])->assertOk()->assertJsonPath('results', true);

        $entry->refresh();
        $this->assertSame(5, $entry->scores['totals']['inattention']['score']);
        $this->assertSame(6, $entry->scores['totals']['inattention']['max']);
        $this->assertSame(0, $entry->scores['totals']['hyperactivity']['score']);
        $this->assertSame(2, $entry->scores['totals']['often_count']['score']);
        $this->assertSame(['Many signs of inattention', 'Hyperactivity result'], array_column($entry->scores['results'], 'title'));
        $this->assertSame("You scored 5 of 6.\n\nOften: 2.", $entry->scores['results'][0]['text']);

        $this->get($entry->url())->assertOk()->assertSee('Many signs of inattention')->assertSee('Inattention:')->assertSee('5 out of 6')
            ->assertSee('Often: 2.')->assertSee('Hyperactivity result');

        $this->assertCount(1, $this->sent);
        $this->assertStringStartsWith('Your results', $this->sent[0]['subject']);
        $this->assertStringContainsString('Hi Sam', $this->sent[0]['body']);
        $this->assertStringContainsString('Many signs of inattention', $this->sent[0]['body']);
        $this->assertStringContainsString($entry->url(), $this->sent[0]['body']);

        $payload = FormWebhook::payload($entry, 'form.completed');
        $this->assertSame('Many signs of inattention', $payload['results']['results'][0]['title']);
    }

    public function test_a_result_never_changes_when_the_quiz_is_edited_later(): void
    {
        $form = $this->quiz();
        $this->get("/f/{$form->slug}");
        $entry = Entry::sole();

        // The draft changes the bands, but nothing is published: people still get the published ones.
        $form->update(['scoring' => FormScoring::clean(['results' => [['total' => 'inattention', 'min' => 0, 'max' => 99, 'title' => 'Draft band']]])]);
        $this->assertTrue($form->fresh()->hasUnpublishedChanges());

        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => [
            'attention' => ['focus' => 'never', 'forget' => 'never'], 'fidget' => 'never', 'email' => 'sam@example.com',
        ]])->assertOk();
        $this->assertSame('Few signs of inattention', $entry->fresh()->scores['results'][0]['title']);

        $form->fresh()->publish();
        $this->assertSame('Few signs of inattention', $entry->fresh()->scores['results'][0]['title'], 'Results are kept with the entry.');
    }

    public function test_hidden_questions_do_not_count_and_scored_ratings_add_their_number(): void
    {
        $fields = FormSchema::clean([['title' => 'A', 'fields' => [
            ['key' => 'knows', 'type' => 'yes_no', 'label' => 'Do you meditate?'],
            ['key' => 'q1', 'type' => 'radio', 'label' => 'Which is right?', 'options' => [['value' => 'a', 'label' => 'A', 'score' => 1], ['value' => 'b', 'label' => 'B', 'score' => 0]],
                'visible_if' => ['field' => 'knows', 'equals' => 'yes']],
            ['key' => 'stars', 'type' => 'rating', 'label' => 'How calm?', 'min' => 1, 'max' => 5, 'scored' => true],
            ['key' => 'picks', 'type' => 'checkbox', 'label' => 'Pick the true ones', 'options' => [
                ['value' => 't1', 'label' => 'True 1', 'score' => 1], ['value' => 't2', 'label' => 'True 2', 'score' => 1], ['value' => 'f1', 'label' => 'False', 'score' => -1]]],
        ]]])[0]['fields'];

        $this->assertSame(['total' => ['score' => 5, 'max' => 7]],
            FormScoring::totals($fields, ['knows' => 'no', 'q1' => 'a', 'stars' => '4', 'picks' => ['t1', 't2', 'f1']]));
        $this->assertSame(['total' => ['score' => 6, 'max' => 8]],
            FormScoring::totals($fields, ['knows' => 'yes', 'q1' => 'a', 'stars' => '4', 'picks' => ['t1', 't2', 'f1']]));
    }

    public function test_scoring_settings_are_checked(): void
    {
        $this->assertNull(FormScoring::clean(''));
        $this->assertNull(FormScoring::clean(['results' => [['title' => 'No rule at all']]]));
        $this->assertNull(FormScoring::clean(['results' => [['min' => 0, 'max' => 5]]]), 'A result needs a title.');
        $this->assertNull(FormScoring::clean(['results' => [['total' => 'unknown', 'min' => 0, 'max' => 1, 'title' => 'Unknown total']]]));
        $clean = FormScoring::clean('{"results":[{"min":0,"max":5,"title":"Low","text":"Hi"}],"email":true}');
        $this->assertSame([['section' => 'total', 'total' => 'total', 'min' => 0, 'max' => 5, 'title' => 'Low', 'text' => 'Hi']], $clean['results']);
        $this->assertTrue($clean['email']);
    }

    public function test_the_self_assessment_template_is_a_working_scored_form(): void
    {
        $t = FormTemplates::get('self_assessment');
        $form = Form::create(['name' => 'Test', 'headline' => $t['headline'], 'steps' => FormSchema::clean($t['steps']), 'scoring' => FormScoring::clean($t['scoring'])]);
        $form->publish();
        $this->get("/f/{$form->slug}");
        $entry = Entry::sole();

        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => [
            'statements' => ['statement_1' => 'often', 'statement_2' => 'often', 'statement_3' => 'never'],
            'first_name' => 'Sam', 'email' => 'sam@example.com', 'consent' => ['yes'],
        ]])->assertOk();

        $this->assertSame('Moderate', $entry->fresh()->scores['results'][0]['title']);
    }

    /** A published form built from a template. */
    private function fromTemplate(string $key): Form
    {
        $t = FormTemplates::get($key);
        $form = Form::create(['name' => $key, 'headline' => $t['headline'], 'thank_you' => $t['thank_you'] ?? null,
            'steps' => FormSchema::clean($t['steps']), 'scoring' => FormScoring::clean($t['scoring'])]);
        $form->publish();

        return $form->fresh();
    }

    /** Answers every ADHD question: the first $inattention and the first $hyperactivity of each nine "often", the rest "never". */
    private function adhdAnswers(int $inattention, int $hyperactivity): array
    {
        $keys = collect(Form::first()->fields())->where('type', 'radio')->where('score_group', '!=', null)->pluck('score_group', 'key');
        $seen = ['inattention' => 0, 'hyperactivity' => 0];
        $answers = [];
        foreach ($keys as $key => $group) {
            $answers[$key] = ++$seen[$group] <= ($group === 'inattention' ? $inattention : $hyperactivity) ? 'often' : 'never';
        }

        return $answers + ['impact_areas' => ['work', 'family'], 'onset' => 'childhood', 'first_name' => 'Sam', 'email' => 'sam@example.com'];
    }

    private function completeQuiz(Form $form, array $answers): Entry
    {
        Entry::query()->delete();
        $this->get("/f/{$form->slug}");
        $entry = Entry::sole();
        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => $answers])->assertOk()->assertJsonPath('ok', true);

        return $entry->fresh();
    }

    public function test_results_can_need_several_totals_pick_the_highest_and_show_one_per_section(): void
    {
        $scoring = FormScoring::clean(['totals' => [['key' => 'a'], ['key' => 'b']], 'show_score' => false, 'results' => [
            ['section' => 'intro', 'always' => true, 'title' => 'Hello', 'text' => 'A {score:a}, B {score:b}'],
            ['section' => 'type', 'when' => [['total' => 'a', 'min' => 2], ['total' => 'b', 'min' => 2]], 'title' => 'Both'],
            ['section' => 'type', 'when' => [['total' => 'a', 'min' => 2]], 'title' => 'Only A'],
            ['section' => 'type', 'always' => true, 'title' => 'Neither'],
            ['section' => 'top', 'highest' => 'a', 'title' => 'A wins'],
            ['section' => 'top', 'highest' => 'b', 'title' => 'B wins'],
            ['total' => 'a', 'min' => 3, 'title' => 'A is high, score shown', 'hide_score' => false],
        ]]);
        $fields = FormSchema::clean([['title' => 'Q', 'fields' => [
            ['key' => 'q1', 'type' => 'radio', 'label' => 'One', 'options' => [['value' => 'a', 'label' => 'A', 'scores' => ['a' => 1]], ['value' => 'b', 'label' => 'B', 'scores' => ['b' => 1]]]],
            ['key' => 'q2', 'type' => 'radio', 'label' => 'Two', 'options' => [['value' => 'a', 'label' => 'A', 'scores' => ['a' => 1]], ['value' => 'b', 'label' => 'B', 'scores' => ['b' => 1]]]],
            ['key' => 'q3', 'type' => 'radio', 'label' => 'Three', 'options' => [['value' => 'a', 'label' => 'A', 'scores' => ['a' => 1]], ['value' => 'b', 'label' => 'B', 'scores' => ['b' => 1]]]],
            ['key' => 'q4', 'type' => 'radio', 'label' => 'Four', 'options' => [['value' => 'a', 'label' => 'A', 'scores' => ['a' => 1]], ['value' => 'b', 'label' => 'B', 'scores' => ['b' => 1]]]],
        ]]])[0]['fields'];
        $titles = fn (array $answers) => collect(FormScoring::results($scoring, $fields, $answers)['results'])->pluck('title')->all();

        // A tie goes to the total named first.
        $this->assertSame(['Hello', 'Both', 'A wins'], $titles(['q1' => 'a', 'q2' => 'a', 'q3' => 'b', 'q4' => 'b']));
        $this->assertSame(['Hello', 'Only A', 'A wins', 'A is high, score shown'], $titles(['q1' => 'a', 'q2' => 'a', 'q3' => 'a', 'q4' => 'b']));
        $this->assertSame(['Hello', 'Neither', 'B wins'], $titles(['q1' => 'b', 'q2' => 'b', 'q3' => 'b', 'q4' => 'a']));

        $results = FormScoring::results($scoring, $fields, ['q1' => 'a', 'q2' => 'a', 'q3' => 'a', 'q4' => 'b']);
        $this->assertSame('A 3, B 1', $results['results'][0]['text']);
        $this->assertNull(FormScoring::scoreLine($results['results'][0], $results), 'An "always" result has no score line.');
        $this->assertNull(FormScoring::scoreLine($results['results'][3], $results), 'Scores are hidden when show_score is off.');
        $shown = FormScoring::results(['show_score' => true] + $scoring, $fields, ['q1' => 'a', 'q2' => 'a', 'q3' => 'a', 'q4' => 'b']);
        $this->assertSame('A: 3 out of 4', FormScoring::scoreLine($shown['results'][3], $shown));
        $this->assertStringContainsString('<a href="https://example.com/x"', FormScoring::html("See https://example.com/x.\n<b>"));
        $this->assertStringContainsString('&lt;b&gt;', FormScoring::html('<b>'));
    }

    public function test_the_adhd_self_assessment_gives_the_right_reflection(): void
    {
        $form = $this->fromTemplate('adhd_reflection');
        $fields = collect($form->fields());
        $this->assertCount(18, $fields->where('type', 'radio')->whereNotNull('score_group'));
        $this->assertTrue($fields->where('type', 'info')->every(fn ($f) => filled($f['label'])), 'No empty section intros.');
        $this->assertSame(6, $fields->where('type', 'info')->filter(fn ($f) => str_ends_with($f['key'], '_intro') && $f['key'] !== 'send_intro')->count());

        $titles = fn (Entry $e) => collect($e->scores['results'])->pluck('title', 'section')->all();

        $combined = $this->completeQuiz($form, $this->adhdAnswers(6, 7));
        $this->assertSame('Combined-type indicators', $titles($combined)['meaning']);
        $this->assertStringContainsString('Inattention indicators: 18 / 36', $combined->scores['results'][0]['text']);
        $this->assertStringContainsString('6 of 9 for inattention; 7 of 9', $combined->scores['results'][0]['text']);
        $this->assertArrayHasKey('impact', $titles($combined));
        $this->assertStringContainsString('most of your life', collect($combined->scores['results'])->firstWhere('section', 'onset')['text']);
        $this->assertStringContainsString('Combined-type indicators', end($this->sent)['body']);

        $this->assertSame('Predominantly inattentive indicators', $titles($this->completeQuiz($form, $this->adhdAnswers(6, 2)))['meaning']);
        $this->assertSame('Predominantly hyperactive / impulsive indicators', $titles($this->completeQuiz($form, $this->adhdAnswers(1, 9)))['meaning']);
        $this->assertSame('Sub-threshold — in the middle band', $titles($this->completeQuiz($form, $this->adhdAnswers(2, 4)))['meaning']);

        $low = $this->completeQuiz($form, ['impact_areas' => ['none'], 'onset' => 'later'] + $this->adhdAnswers(0, 0));
        $this->assertSame('Few ADHD-style indicators today', $titles($low)['meaning']);
        $this->assertArrayNotHasKey('impact', $titles($low));
        $this->assertStringContainsString('later in life', collect($low->scores['results'])->firstWhere('section', 'onset')['text']);

        $this->get("/f/{$form->slug}/{$low->token}")->assertOk()->assertSee('Few ADHD-style indicators today')
            ->assertSee('href="https://martinpavion.com/spiritual-hypnosis-immersion/"', false)->assertDontSee('out of 36');
    }

    public function test_the_blocks_to_success_quiz_names_the_block_chosen_most(): void
    {
        $form = $this->fromTemplate('blocks_to_success');
        $questions = collect($form->fields())->where('type', 'radio')->pluck('key')->all();
        $this->assertCount(7, $questions);
        $pick = fn (array $blocks) => array_combine($questions, $blocks) + ['first_name' => 'Sam', 'email' => 'sam@example.com'];

        $entry = $this->completeQuiz($form, $pick(['martyr', 'martyr', 'martyr', 'imposter', 'perfectionist', 'martyr', 'imposter']));
        $this->assertCount(1, $entry->scores['results']);
        $this->assertSame('Your #1 block: The Martyr', $entry->scores['results'][0]['title']);
        $this->assertStringContainsString('4 times out of 7', $entry->scores['results'][0]['text']);

        // 3 / 3 / 1: a tie goes to the block listed first (the Perfectionist).
        $tie = $this->completeQuiz($form, $pick(['imposter', 'imposter', 'imposter', 'perfectionist', 'perfectionist', 'perfectionist', 'martyr']));
        $this->assertSame('Your #1 block: The Perfectionist', $tie->scores['results'][0]['title']);
    }
}
