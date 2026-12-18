<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Site;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The admin is plain; the hand-drawn sketch is an optional style for forms, set on a website or a form. */
class FormStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_admin_no_longer_loads_the_hand_drawn_look(): void
    {
        $this->actingAs($this->admin());
        $this->get('/admin/forms')->assertOk()->assertDontSee('admin-theme.css', false)->assertDontSee('sketch.css', false);
    }

    public function test_forms_follow_their_website_s_style_unless_they_choose_one(): void
    {
        $site = Site::create(['workspace_id' => Workspace::main()->id, 'name' => 'spiritualjourneywork.com', 'look' => 'sketch']);
        $form = $this->makeForm(['site_id' => $site->id, 'slug' => 'reflect']);
        $this->assertSame('site', $form->look, 'New forms follow their website.');
        $this->assertSame('sketch', $form->style());

        $form->update(['look' => 'standard']);
        $this->assertSame('standard', $form->fresh()->style());

        $site->update(['look' => null]);
        $form->update(['look' => 'sketch']);
        $this->assertSame('sketch', $form->fresh()->style(), 'A form can choose the sketch on its own.');
    }

    public function test_a_sketch_form_loads_its_style_and_a_standard_one_does_not(): void
    {
        $sketch = $this->makeForm(['slug' => 'sketchy', 'look' => 'sketch']);
        $plain = $this->makeForm(['slug' => 'plain']);

        $this->get('/f/sketchy');
        $this->get('/f/sketchy/'.Entry::where('form_id', $sketch->id)->value('token'))->assertOk()
            ->assertSee('/f/sketchy/style/sketch.css', false)->assertSee('look-sketch', false);
        $this->get('/f/plain');
        $this->get('/f/plain/'.Entry::where('form_id', $plain->id)->value('token'))->assertOk()->assertDontSee('sketch.css', false);

        $this->get('/f/sketchy/style/sketch.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
        $this->get('/f/sketchy/style/patrick-hand.woff2')->assertOk()->assertHeader('Content-Type', 'font/woff2');
        $this->get('/f/sketchy/style/form-builder.js')->assertNotFound();
    }

    public function test_the_builder_preview_shows_the_sketch_too(): void
    {
        $form = $this->makeForm(['look' => 'sketch']);
        $this->actingAs($this->admin())->get("/admin/form-preview/{$form->id}")->assertOk()
            ->assertSee('/admin/builder-assets/sketch.css', false)->assertSee('look-sketch', false);
    }

    public function test_style_can_be_set_in_the_admin(): void
    {
        $this->actingAs($this->admin());
        $site = Site::create(['workspace_id' => Workspace::main()->id, 'name' => 'Example']);
        $form = $this->makeForm(['site_id' => $site->id]);
        $this->get("/admin/sites/{$site->id}/edit")->assertOk()->assertSee('Hand-drawn sketch');
        $this->get("/admin/forms/{$form->id}/edit")->assertOk()->assertSee('Same as the website');
    }
}
