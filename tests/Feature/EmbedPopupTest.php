<?php

namespace Tests\Feature;

use App\Models\Entry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmbedPopupTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_embed_script_knows_its_form_and_offers_a_pop_up(): void
    {
        $form = $this->makeForm();

        $js = $this->get("/f/{$form->slug}/embed.js")->assertOk()->getContent();

        $this->assertStringContainsString('var SLUG = '.json_encode($form->slug).';', $js);
        $this->assertStringContainsString("me.hasAttribute('data-popup')", $js);
        $this->assertStringContainsString('data-fap-open', $js);
        $this->assertStringContainsString('window.FormsAndPages', $js);
        // Triggers, the button and the quiet period are all there.
        foreach (["kind === 'delay'", "kind === 'exit'", "kind === 'scroll'", "getAttribute('data-button')", "getAttribute('data-popup-days')"] as $bit) {
            $this->assertStringContainsString($bit, $js);
        }
    }

    public function test_loading_the_script_starts_no_entry(): void
    {
        $form = $this->makeForm();

        $this->get("/f/{$form->slug}/embed.js")->assertOk();

        $this->assertSame(0, Entry::count());
    }

    public function test_the_form_tells_its_pop_up_when_escape_is_pressed(): void
    {
        $form = $this->makeForm();
        $this->get("/f/{$form->slug}?embed=1");
        $entry = Entry::sole();

        $this->get(route('forms.show', [$form->slug, $entry->token]).'?embed=1')
            ->assertOk()
            ->assertSee("tellHost({ type: 'escape' })", false);
    }
}
