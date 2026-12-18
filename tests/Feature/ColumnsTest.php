<?php

namespace Tests\Feature;

use App\Filament\Resources\Forms\Pages\BuildForm;
use App\Services\Forms\FormSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Questions can be half or a third of the row and sit side by side. */
class ColumnsTest extends TestCase
{
    use RefreshDatabase;

    private function step(array $widths): array
    {
        $fields = [];
        foreach ($widths as $key => $width) {
            $fields[] = ['key' => $key, 'type' => 'text', 'label' => ucfirst($key)] + ($width ? ['width' => $width] : []);
        }

        return [['title' => 'About you', 'fields' => $fields]];
    }

    public function test_widths_are_kept_and_unknown_ones_dropped(): void
    {
        $steps = FormSchema::clean($this->step(['first' => 'half', 'last' => 'quarter', 'town' => 'third']));
        $this->assertSame('half', $steps[0]['fields'][0]['width']);
        $this->assertArrayNotHasKey('width', $steps[0]['fields'][1]);
        $this->assertSame('third', $steps[0]['fields'][2]['width']);
    }

    public function test_questions_share_a_row_while_it_has_room(): void
    {
        $steps = FormSchema::clean($this->step(['first' => 'half', 'last' => 'half', 'email' => null, 'a' => 'third', 'b' => 'third', 'c' => 'third', 'd' => 'half', 'e' => 'half', 'f' => 'half']));
        $rows = collect(FormSchema::toSurvey($steps)['pages'][0]['elements'])->mapWithKeys(fn ($e) => [$e['name'] => isset($e['startWithNewLine']) ? 'beside' : 'new row']);

        $this->assertSame(['first' => 'new row', 'last' => 'beside', 'email' => 'new row', 'a' => 'new row', 'b' => 'beside', 'c' => 'beside',
            'd' => 'new row', 'e' => 'beside', 'f' => 'new row'], $rows->all());
        $first = FormSchema::toSurvey($steps)['pages'][0]['elements'][0];
        $this->assertSame('50%', $first['width']);
        $this->assertSame('220px', $first['minWidth'], 'Narrow screens put them one under another.');
    }

    public function test_the_builder_saves_widths(): void
    {
        $form = $this->makeForm();
        $this->actingAs($this->admin());
        $steps = $form->steps;
        $steps[0]['fields'][0]['width'] = 'half';
        $steps[0]['fields'][1]['width'] = 'half';

        $this->assertTrue(Livewire::test(BuildForm::class, ['record' => $form->id])->instance()->saveDraft(json_encode($steps))['ok']);
        $this->assertSame('half', $form->fresh()->steps[0]['fields'][1]['width']);
        $this->get("/admin/forms/{$form->id}/build")->assertOk()->assertSee('Width on')->assertSee('Tablet')->assertSee('Phone');
    }

    public function test_tablet_and_phone_widths_default_sensibly_and_can_be_set(): void
    {
        $steps = FormSchema::clean($this->step(['first' => 'half', 'a' => 'third', 'email' => null]));
        $steps[0]['fields'][1]['width_phone'] = 'half';
        $steps = FormSchema::clean($steps);
        [$first, $a, $email] = $steps[0]['fields'];

        $this->assertSame(['half', 'half', 'full'], [FormSchema::widthOn($first, 'desktop'), FormSchema::widthOn($first, 'tablet'), FormSchema::widthOn($first, 'phone')]);
        $this->assertSame(['third', 'half', 'half'], [FormSchema::widthOn($a, 'desktop'), FormSchema::widthOn($a, 'tablet'), FormSchema::widthOn($a, 'phone')]);
        $this->assertSame('full', FormSchema::widthOn($email, 'tablet'), 'Full on desktop stays full everywhere.');

        $css = FormSchema::layoutCss($steps);
        $this->assertStringContainsString('html[data-device="phone"] .sd-element-wrapper:has(> [data-name="a"]){flex:1 1 50%', $css);
        $this->assertStringContainsString('html[data-device="phone"] .sd-element-wrapper:has(> [data-name="first"]){flex:1 1 100%', $css);
        $this->assertStringNotContainsString('"email"', $css);
    }

    public function test_device_widths_without_a_desktop_width_are_dropped(): void
    {
        $steps = FormSchema::clean([['title' => 'S', 'fields' => [['key' => 'x', 'type' => 'text', 'label' => 'X', 'width_phone' => 'half', 'width_tablet' => 'wide']]]]);
        $this->assertArrayNotHasKey('width_phone', $steps[0]['fields'][0]);
        $this->assertArrayNotHasKey('width_tablet', $steps[0]['fields'][0]);
    }

    public function test_the_form_page_and_embed_carry_the_screen_layout(): void
    {
        $steps = $this->step(['first' => 'half', 'last' => 'half']);
        $form = $this->makeForm(['steps' => $steps]);
        $form->publish();

        $this->followingRedirects()->get('/f/'.$form->slug)->assertOk()->assertSee('data-device', false)->assertSee('[data-name="last"]', false);
        $this->assertStringContainsString('vw=1400', $this->get('/f/'.$form->slug.'?embed=1&vw=1400')->headers->get('Location'));
        $this->get('/f/'.$form->slug.'/embed.js')->assertOk()->assertSee("q.set('vw'", false)->assertSee("type: 'screen'", false);
        $this->actingAs($this->admin());
        $this->get(route('admin.forms.preview', $form))->assertOk()->assertSee('[data-name="first"]', false)->assertSee('Thank-you page');
    }
}
