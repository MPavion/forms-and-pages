<?php

namespace Tests\Feature;

use App\Services\Forms\FormBuilder;
use App\Services\Forms\FormSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Headline, separator and image sit in the form but are never answered (Martin, 2026-12-18). */
class LayoutItemsTest extends TestCase
{
    use RefreshDatabase;

    private function steps(): array
    {
        return FormSchema::clean([['title' => 'About you', 'fields' => [
            ['key' => 'top', 'type' => 'heading', 'label' => 'About <you>', 'help' => 'Two minutes', 'required' => true],
            ['key' => 'line', 'type' => 'divider', 'label' => 'Separator'],
            ['key' => 'pic', 'type' => 'image', 'label' => 'A calm lake', 'src' => 'https://example.com/lake.jpg'],
            ['key' => 'bad_pic', 'type' => 'image', 'label' => 'Bad', 'src' => 'javascript:alert(1)'],
            ['key' => 'name', 'type' => 'text', 'label' => 'Name', 'required' => true],
        ]]]);
    }

    public function test_layout_items_are_kept_and_never_required(): void
    {
        $fields = collect($this->steps()[0]['fields'])->keyBy('key');
        $this->assertArrayNotHasKey('required', $fields['top']);
        $this->assertSame('https://example.com/lake.jpg', $fields['pic']['src']);
        $this->assertArrayNotHasKey('src', $fields['bad_pic'], 'Only https pictures are shown.');
        $this->assertTrue(FormSchema::isDisplay($fields['line']));
    }

    public function test_they_show_as_html_and_are_escaped(): void
    {
        $els = collect(FormSchema::toSurvey($this->steps())['pages'][0]['elements'])->keyBy('name');
        $this->assertSame('html', $els['top']['type']);
        $this->assertStringContainsString('About &lt;you&gt;', $els['top']['html']);
        $this->assertStringContainsString('<hr', $els['line']['html']);
        $this->assertStringContainsString('src="https://example.com/lake.jpg" alt="A calm lake"', $els['pic']['html']);
        $this->assertSame('', $els['bad_pic']['html']);
    }

    public function test_the_builder_offers_them_and_tick_boxes_with_pictures_is_a_switch(): void
    {
        $this->assertSame(['heading', 'info', 'divider', 'image'], FormBuilder::GROUPS['Layout']);
        $this->assertNotContains('choice_images', FormBuilder::GROUPS['Choices']);
        $form = $this->makeForm();
        $this->actingAs($this->admin());
        $this->get("/admin/forms/{$form->id}/build")->assertOk()->assertSee('Page break (starts a new step)')
            ->assertSee('Show pictures with the choices')->assertSee('fb-bar', false);
    }

    public function test_the_form_page_styles_layout_items(): void
    {
        $form = $this->makeForm(['steps' => $this->steps()]);
        $form->publish();
        $this->followingRedirects()->get('/f/'.$form->slug)->assertOk()->assertSee('fap-heading', false);
    }
}
