<?php

namespace Tests\Feature;

use App\Models\Form;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Animation between steps and on hover and click: none, subtle or lively, per website or per form. */
class FormMotionTest extends TestCase
{
    use RefreshDatabase;

    public function test_forms_follow_their_website_and_default_to_subtle(): void
    {
        $form = $this->makeForm();
        $this->assertSame('subtle', $form->motion());

        $site = Site::create(['workspace_id' => $form->workspace_id, 'name' => 'martinpavion.com', 'domains' => 'martinpavion.com', 'motion' => 'lively']);
        $form->update(['site_id' => $site->id]);
        $this->assertSame('lively', $form->fresh()->motion());

        $form->update(['motion' => 'none']);
        $this->assertSame('none', $form->fresh()->motion());

        $form->update(['motion' => 'nonsense']);
        $this->assertSame('lively', $form->fresh()->motion());
    }

    public function test_the_page_carries_the_animation_and_respects_reduced_motion(): void
    {
        $form = $this->makeForm(['motion' => 'lively']);
        $form->publish();
        $this->followingRedirects()->get('/f/'.$form->slug)->assertOk()
            ->assertSee('motion-lively', false)
            ->assertSee('prefers-reduced-motion: no-preference', false)
            ->assertSee('window.fapMotion', false);
    }

    public function test_duplicates_keep_the_animation(): void
    {
        $form = $this->makeForm(['motion' => 'none']);
        $this->assertSame('none', $form->duplicate()->motion);
        $this->assertArrayHasKey('lively', Form::MOTIONS);
    }

    public function test_the_embed_passes_the_host_pages_style_variables(): void
    {
        $form = $this->makeForm();
        $form->publish();
        $this->get('/f/'.$form->slug.'/embed.js')->assertOk()
            ->assertSee("colour: '--fap-colour'", false)->assertSee("radius: '--fap-radius'", false)->assertSee("type: 'style'", false);
        $this->followingRedirects()->get('/f/'.$form->slug.'?embed=1')->assertOk()
            ->assertSee("d.type !== 'style'", false)->assertSee('--fap-host-font', false);
    }
}
