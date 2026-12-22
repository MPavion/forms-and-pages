<?php

namespace Tests\Feature;

use App\Services\Forms\FormScoring;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Quizzes and self-assessments look playful: pictures, answers as cards and livelier movement. */
class QuizLookTest extends TestCase
{
    use RefreshDatabase;

    private function quiz(array $attributes = [])
    {
        return $this->makeForm($attributes + [
            'steps' => [['title' => 'One', 'fields' => [
                ['key' => 'pic', 'type' => 'image', 'label' => 'A hamster', 'src' => 'https://formsandpages.com/f/pictures/worrier-1.webp'],
                ['key' => 'night', 'type' => 'radio', 'label' => 'Awake at 3am?', 'required' => true, 'options' => [
                    ['value' => 'yes', 'label' => 'Yes', 'score' => 1], ['value' => 'no', 'label' => 'No', 'score' => 0]]],
            ]]],
            'scoring' => ['results' => [['min' => 1, 'title' => 'A worrier', 'text' => 'Sleep well.'], ['max' => 0, 'title' => 'A sleeper', 'text' => 'Lucky you.']]],
        ]);
    }

    public function test_the_pictures_are_served_and_unknown_ones_are_not_found(): void
    {
        $this->get('/f/pictures/worrier-1.webp')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/f/pictures/not-there.webp')->assertNotFound();
    }

    public function test_quizzes_get_the_playful_look_and_other_forms_do_not(): void
    {
        $quiz = $this->quiz();
        $quiz->publish();
        $this->assertSame('lively', $quiz->fresh()->motion());
        $this->followingRedirects()->get('/f/'.$quiz->slug)->assertOk()->assertSee('look-quiz motion-lively', false);

        $plain = $this->makeForm(['slug' => 'plain-form']);
        $plain->publish();
        $this->assertSame('subtle', $plain->fresh()->motion());
        $this->followingRedirects()->get('/f/plain-form')->assertOk()->assertDontSee('look-quiz motion', false);
    }

    public function test_a_chosen_animation_still_wins(): void
    {
        $this->assertSame('none', $this->quiz(['motion' => 'none'])->motion());
        $this->assertSame('subtle', $this->quiz(['slug' => 'calm-quiz', 'motion' => 'subtle'])->motion());
    }

    public function test_the_first_picture_is_shown_above_the_results(): void
    {
        $quiz = $this->quiz();
        $quiz->publish();
        $this->get('/f/'.$quiz->slug);
        $entry = $quiz->entries()->firstOrFail();
        $this->postJson("/f/{$quiz->slug}/{$entry->token}/complete", ['answers' => ['night' => 'yes']])->assertOk();
        $this->get("/f/{$quiz->slug}/{$entry->token}")->assertOk()->assertSee('A worrier')
            ->assertSee('fap-cover', false)->assertSee('/f/pictures/worrier-1.webp', false);
    }

    public function test_the_sign_up_quiz_drafts_get_a_picture_on_every_step(): void
    {
        $steps = [
            ['title' => 'One', 'fields' => [['key' => 'pic1', 'type' => 'image', 'label' => 'Old', 'src' => 'https://formsandpages.com/f/pictures/old.webp'], ['key' => 'a', 'type' => 'text', 'label' => 'A']]],
            ['title' => 'Two', 'fields' => [['key' => 'b', 'type' => 'text', 'label' => 'B']]],
            ['title' => 'Last', 'fields' => [['key' => 'email', 'type' => 'email', 'label' => 'Email']]],
        ];
        $published = $this->makeForm(['slug' => 'are-you-an-old-soul-ksjbb', 'steps' => $steps]);
        $draft = $this->makeForm(['slug' => 'what-kind-of-worrier-are-you-z1klu', 'steps' => $steps]);
        $draft->forceFill(['published_version_id' => null])->save();

        $migration = require database_path('migrations/2026_12_22_000400_put_pictures_in_the_quiz_drafts.php');
        $migration->up();
        $migration->up(); // running it twice adds nothing

        $fields = array_column($draft->fresh()->steps, 'fields');
        $this->assertSame([2, 2, 2], array_map('count', $fields));
        $this->assertStringEndsWith('/worrier-1.webp', $fields[0][0]['src']);
        $this->assertStringEndsWith('/worrier-2.webp', $fields[1][0]['src']);
        $this->assertStringEndsWith('/ready-mp.webp', $fields[2][0]['src']);
        $this->assertSame('a', $fields[0][1]['key']);
        $this->assertSame($steps, $published->fresh()->steps);
        foreach ($migration::QUIZZES as [$picture, $site]) {
            foreach (["{$picture}-1", "{$picture}-2", "{$picture}-3", "ready-{$site}"] as $name) {
                $this->assertFileExists(public_path("forms/pictures/{$name}.webp"));
            }
        }
    }

    public function test_results_shown_to_everyone_survive_being_saved_again(): void
    {
        $once = FormScoring::clean(['results' => [
            ['min' => 0, 'title' => 'Result', 'text' => 'x'],
            ['section' => 'note', 'always' => true, 'title' => 'Please note', 'text' => 'y'],
        ]]);
        $this->assertSame($once, FormScoring::clean($once));

        // Saved before `always` was kept.
        $old = $once;
        unset($old['results'][1]['always']);
        $this->assertSame(['Result', 'Please note'], array_column(FormScoring::clean($old)['results'], 'title'));
        $this->assertNull(FormScoring::clean(['results' => [['title' => 'No rule']]]));
    }
}
