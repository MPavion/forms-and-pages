<?php

namespace Tests\Feature;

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
}
