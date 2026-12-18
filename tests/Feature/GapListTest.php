<?php

namespace Tests\Feature;

use App\Models\Form;
use App\Services\Forms\FormSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Placeholders, button wording, the plain style, formatted text blocks and long drop-downs (gap list, 2026-12-18). */
class GapListTest extends TestCase
{
    use RefreshDatabase;

    public function test_placeholders_are_kept_for_boxes_and_shown(): void
    {
        $steps = FormSchema::clean([['title' => 'S', 'fields' => [
            ['key' => 'name', 'type' => 'text', 'label' => 'Name', 'placeholder' => 'e.g. Jane'],
            ['key' => 'agree', 'type' => 'yes_no', 'label' => 'Agree?', 'placeholder' => 'ignored'],
        ]]]);
        $this->assertSame('e.g. Jane', $steps[0]['fields'][0]['placeholder']);
        $this->assertArrayNotHasKey('placeholder', $steps[0]['fields'][1]);
        $this->assertSame('e.g. Jane', FormSchema::toSurvey($steps)['pages'][0]['elements'][0]['placeholder']);
    }

    public function test_button_wording_reaches_the_form(): void
    {
        $form = $this->makeForm(['button_texts' => ['submit' => 'Send my answers', 'next' => '', 'back' => 'Go back']]);
        $survey = $form->withButtons(FormSchema::toSurvey($form->steps));
        $this->assertSame(['Send my answers', 'Next', 'Go back'], [$survey['completeText'], $survey['pageNextText'], $survey['pagePrevText']]);

        $form->publish();
        $this->followingRedirects()->get('/f/'.$form->slug)->assertOk()->assertSee('Send my answers');
    }

    public function test_the_plain_style_drops_the_boxes(): void
    {
        $form = $this->makeForm(['look' => 'plain']);
        $this->assertSame('plain', $form->style());
        $form->publish();
        $this->followingRedirects()->get('/f/'.$form->slug)->assertOk()->assertSee('look-plain', false);
        $this->assertArrayHasKey('plain', Form::LOOKS);
    }

    public function test_text_blocks_allow_simple_formatting_but_no_html(): void
    {
        $html = FormSchema::richText("**Bold** and [a link](https://example.com)\n<script>alert(1)</script> [bad](javascript:alert(1))");
        $this->assertStringContainsString('<strong>Bold</strong>', $html);
        $this->assertStringContainsString('target="_blank" rel="noopener" href="https://example.com"', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('href="javascript', $html);
    }

    public function test_drop_downs_can_be_long_but_tick_boxes_cannot(): void
    {
        $years = array_map(fn ($y) => ['value' => (string) $y, 'label' => (string) $y], range(1920, 2026));
        $steps = FormSchema::clean([['title' => 'S', 'fields' => [
            ['key' => 'year', 'type' => 'dropdown', 'label' => 'Year', 'options' => $years],
            ['key' => 'ticks', 'type' => 'checkbox', 'label' => 'Ticks', 'options' => $years],
        ]]]);
        $this->assertCount(107, $steps[0]['fields'][0]['options']);
        $this->assertCount(FormSchema::MAX_OPTIONS, $steps[0]['fields'][1]['options']);
    }

    public function test_settings_and_builder_offer_the_new_options(): void
    {
        $form = $this->makeForm();
        $this->actingAs($this->admin());
        $this->get("/admin/forms/{$form->id}/edit")->assertOk()->assertSee('Submit button');
        $this->get("/admin/forms/{$form->id}/build")->assertOk()->assertSee('Example text');
    }
}
