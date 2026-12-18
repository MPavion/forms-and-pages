<?php

namespace Tests\Feature;

use App\Filament\Resources\Sites\Pages\EditSite;
use App\Models\Entry;
use App\Models\Form;
use App\Models\Site;
use App\Models\Workspace;
use App\Services\Forms\SiteBranding;
use App\Services\Reports\BrainClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A website's colour, fonts and logo come from its brand item in the brain unless typed in the admin. */
class SiteBrandingTest extends TestCase
{
    use RefreshDatabase;

    /** Lines in the shape of the martinpavion.com Visual Identity item (#99). */
    private const KIT = "#99 martinpavion.com: Visual Identity (Brand Kit)\n"
        ."| Warm Rust (Coral) | `#C97A5C` | 201, 122, 92 | CTAs, buttons, highlights, accents only | Energy |\n"
        ."| Dark Warm Gray | `#3C2F2F` | 60, 47, 47 | Headlines, main text, footer | Authority |\n"
        ."| Headlines | **Lora** (serif, Google Fonts) | 600 | Georgia, serif | H1–H3 |\n"
        ."| Body | **Poppins** (sans, Google Fonts) | 400 body | Segoe UI | Body |\n"
        ."Full-colour logo: https://martinpavion.com/brand/logo.svg\n";

    protected function tearDown(): void
    {
        BrainClient::$fake = null;
        parent::tearDown();
    }

    public function test_it_reads_a_brand_kit_written_for_people(): void
    {
        $this->assertSame(['colour' => '#C97A5C', 'heading_font' => 'Lora', 'body_font' => 'Poppins', 'logo' => 'https://martinpavion.com/brand/logo.svg'],
            SiteBranding::parse(self::KIT));
    }

    public function test_explicit_forms_lines_win(): void
    {
        $brand = SiteBranding::parse(self::KIT."forms-colour: #3C2F2F\nforms-style: sketch\nforms-font: Inter\n");
        $this->assertSame('#3C2F2F', $brand['colour']);
        $this->assertSame('sketch', $brand['style']);
        $this->assertSame('Inter', $brand['body_font']);
    }

    public function test_unsafe_values_are_ignored(): void
    {
        $brand = SiteBranding::parse("| Body | **Poppins'; } body { x** |\nforms-logo: javascript:alert(1)\nforms-colour: red\n");
        $this->assertSame([], $brand);
    }

    public function test_forms_use_the_brain_branding_and_typed_values_override_it(): void
    {
        BrainClient::$fake = fn (int $id) => ['title' => 'Kit', 'text' => self::KIT];
        $site = Site::create(['workspace_id' => Workspace::main()->id, 'name' => 'martinpavion.com', 'brain_item_id' => 99]);
        $this->assertTrue(app(SiteBranding::class)->refresh($site));
        $form = $this->makeForm(['site_id' => $site->id, 'slug' => 'kit']);

        $this->assertSame(Form::readable('#C97A5C'), $form->fresh()->colour());
        $this->assertSame('https://martinpavion.com/brand/logo.svg', $form->fresh()->logo());
        $this->get('/f/kit');
        $this->get('/f/kit/'.Entry::value('token'))->assertOk()->assertSee("'Poppins'", false)->assertSee("'Lora'", false);

        $site->update(['brand_colour' => '#123456', 'font' => 'serif']);
        $this->assertSame('#123456', $form->fresh()->colour(), 'Typed on the website wins over the brain.');
        $this->assertStringStartsWith('Georgia', $form->fresh()->fontStack());
    }

    public function test_light_brand_colours_are_darkened_until_white_text_is_readable(): void
    {
        $this->assertSame('#123456', Form::readable('#123456'), 'Dark enough colours stay as they are.');
        $darker = Form::readable('#C97A5C');
        $this->assertNotSame('#c97a5c', strtolower($darker));
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $darker);
    }

    public function test_a_failed_fetch_is_shown_and_keeps_the_old_branding(): void
    {
        BrainClient::$fake = fn (int $id) => throw new \RuntimeException('The brain could not find item #5.');
        $site = Site::create(['workspace_id' => Workspace::main()->id, 'name' => 'x', 'brain_item_id' => 5, 'brain_brand' => ['colour' => '#123456']]);
        $this->assertFalse(app(SiteBranding::class)->refresh($site));
        $this->assertSame('The brain could not find item #5.', $site->fresh()->brain_error);
        $this->assertSame('#123456', $site->fresh()->colour());
    }

    public function test_linking_a_brain_item_in_the_admin_fetches_it(): void
    {
        BrainClient::$fake = fn (int $id) => ['title' => 'Kit', 'text' => self::KIT];
        $this->actingAs($this->admin());
        $site = Site::create(['workspace_id' => Workspace::main()->id, 'name' => 'martinpavion.com']);

        Livewire::test(EditSite::class, ['record' => $site->id])->fillForm(['brain_item_id' => 99])->call('save')->assertHasNoFormErrors();

        $this->assertSame('#C97A5C', $site->fresh()->brain_brand['colour']);
        $this->get("/admin/sites/{$site->id}/edit")->assertOk()->assertSee('Branding from the brain')->assertSee('Headings Lora');
        $this->artisan('sites:sync-branding')->assertSuccessful();
    }
}
