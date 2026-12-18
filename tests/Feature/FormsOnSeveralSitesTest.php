<?php

namespace Tests\Feature;

use App\Filament\Resources\Entries\Pages\ListEntries;
use App\Filament\Resources\Forms\Pages\ListForms;
use App\Models\Entry;
use App\Models\Form;
use App\Models\Site;
use App\Models\Workspace;
use App\Services\Forms\FormMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** One form shown on several websites, each in its own look, embedded or on its own page. */
class FormsOnSeveralSitesTest extends TestCase
{
    use RefreshDatabase;

    private Site $main;

    private Site $spiritual;

    private Form $form;

    protected function setUp(): void
    {
        parent::setUp();
        $ws = Workspace::main()->id;
        $this->main = Site::create(['workspace_id' => $ws, 'name' => 'martinpavion.com', 'domains' => 'martinpavion.com',
            'from_name' => 'Martin Pavion', 'from_email' => 'hello@martinpavion.com', 'brand_colour' => '#112233', 'logo_url' => 'https://martinpavion.com/logo.png']);
        $this->spiritual = Site::create(['workspace_id' => $ws, 'name' => 'spiritualjourneywork.com', 'domains' => "spiritualjourneywork.com\nwww.spiritualjourneywork.com",
            'from_name' => 'Spiritual Journey Work', 'from_email' => 'hello@spiritualjourneywork.com', 'brand_colour' => '#aa3366', 'font' => 'serif',
            'privacy_email' => 'privacy@spiritualjourneywork.com']);
        $this->form = $this->makeForm(['site_id' => $this->main->id, 'slug' => 'adhd-check']);
        $this->form->sites()->attach($this->spiritual);
    }

    public function test_websites_get_a_short_name_for_links(): void
    {
        $this->assertSame('martinpavion-com', $this->main->slug);
        $this->assertSame('spiritualjourneywork-com', $this->spiritual->slug);
        $again = Site::create(['workspace_id' => $this->main->workspace_id, 'name' => 'martinpavion.com']);
        $this->assertSame('martinpavion-com-2', $again->slug, 'Short names never clash.');
    }

    public function test_the_form_may_be_framed_by_all_its_websites(): void
    {
        $csp = $this->form->fresh()->frameAncestors();
        $this->assertStringContainsString('https://martinpavion.com', $csp);
        $this->assertStringContainsString('https://www.spiritualjourneywork.com', $csp);
    }

    public function test_an_embed_on_the_second_website_uses_its_look_and_remembers_it(): void
    {
        $this->get('/f/adhd-check?embed=1&src='.urlencode('https://www.spiritualjourneywork.com/adhd'))->assertRedirect();
        $entry = Entry::latest('id')->first();
        $this->assertSame($this->spiritual->id, $entry->site_id);

        $this->get("/f/adhd-check/{$entry->token}?embed=1")->assertOk()
            ->assertSee('--brand: #aa3366', false)->assertSee('Georgia', false)
            ->assertSee('spiritualjourneywork.com')->assertSee('site=spiritualjourneywork-com', false)
            ->assertDontSee('martinpavion.com/logo.png', false);
    }

    public function test_the_hosted_link_for_a_website_uses_its_look(): void
    {
        $url = $this->form->fresh()->publicUrl($this->spiritual);
        $this->assertStringEndsWith('/f/adhd-check?site=spiritualjourneywork-com', $url);
        $this->assertStringEndsWith('/f/adhd-check', $this->form->fresh()->publicUrl($this->main), 'The main website needs nothing extra.');

        $this->get('/f/adhd-check?site=spiritualjourneywork-com');
        $this->assertSame($this->spiritual->id, Entry::latest('id')->first()->site_id);
    }

    public function test_anything_else_uses_the_main_website(): void
    {
        $other = Site::create(['workspace_id' => $this->main->workspace_id, 'name' => 'Not on this form', 'domains' => 'elsewhere.com']);
        $this->get('/f/adhd-check?site='.$other->slug);
        $this->get('/f/adhd-check?embed=1&src='.urlencode('https://elsewhere.com/page'));
        $this->get('/f/adhd-check');

        $this->assertSame([$this->main->id], Entry::pluck('site_id')->unique()->values()->all());
        $token = Entry::first()->token;
        $this->get("/f/adhd-check/{$token}")->assertSee('--brand: #112233', false)->assertSee('martinpavion.com/logo.png', false);
    }

    public function test_the_privacy_notice_follows_the_website(): void
    {
        $this->get('/f/adhd-check/privacy?site=spiritualjourneywork-com')->assertOk()->assertSee('privacy@spiritualjourneywork.com');
        $this->get('/f/adhd-check/privacy')->assertOk()->assertDontSee('privacy@spiritualjourneywork.com');
    }

    public function test_emails_go_out_in_the_name_of_the_website_the_person_used(): void
    {
        $this->get('/f/adhd-check?site=spiritualjourneywork-com');
        $entry = Entry::latest('id')->first();

        $this->assertTrue(app(FormMailer::class)->send($entry, 'sam@example.com', 'Thanks', 'Hello'));

        $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame('hello@spiritualjourneywork.com', $sent->getFrom()[0]->getAddress());
        $this->assertSame('Spiritual Journey Work', $sent->getFrom()[0]->getName());
    }

    public function test_a_website_s_look_wins_and_the_form_s_own_look_fills_gaps(): void
    {
        $form = $this->form->fresh();
        $form->update(['brand_colour' => '#000000', 'logo_url' => 'https://example.com/form-logo.png']);
        $this->spiritual->update(['logo_url' => null]);

        $form->forSite($this->spiritual);
        $this->assertSame('#aa3366', $form->colour());
        $this->assertSame('https://example.com/form-logo.png', $form->logo());

        $form->forSite(null);
        $this->assertSame('#112233', $form->colour());
    }

    public function test_websites_of_another_workspace_are_ignored(): void
    {
        $theirs = Site::create(['workspace_id' => Workspace::create(['name' => 'Someone else'])->id, 'name' => 'Theirs', 'brand_colour' => '#ffffff']);
        $this->assertSame('#112233', $this->form->fresh()->forSite($theirs)->colour());
    }

    public function test_the_admin_lists_filter_by_website_including_shared_forms(): void
    {
        $this->actingAs($this->admin());
        $onlyMain = $this->makeForm(['site_id' => $this->main->id, 'name' => 'Only main']);

        Livewire::test(ListForms::class)->set('activeTab', 'site-'.$this->spiritual->id)
            ->assertCanSeeTableRecords([$this->form])->assertCanNotSeeTableRecords([$onlyMain]);

        $this->get('/f/adhd-check?site=spiritualjourneywork-com');
        $this->get('/f/adhd-check');
        [$spiritualEntry, $mainEntry] = [Entry::where('site_id', $this->spiritual->id)->first(), Entry::where('site_id', $this->main->id)->first()];
        $old = Entry::create(['form_id' => $this->form->id, 'status' => 'opened']); // from before entries remembered their website

        Livewire::test(ListEntries::class)->filterTable('site_id', $this->spiritual->id)
            ->assertCanSeeTableRecords([$spiritualEntry])->assertCanNotSeeTableRecords([$mainEntry, $old]);
        Livewire::test(ListEntries::class)->filterTable('site_id', $this->main->id)
            ->assertCanSeeTableRecords([$mainEntry, $old])->assertCanNotSeeTableRecords([$spiritualEntry]);

        $this->get("/admin/forms/{$this->form->id}/edit")->assertOk()
            ->assertSee('Also on these websites')->assertSee('is:inline', false)->assertSee('site=spiritualjourneywork-com', false);
        $this->get("/admin/sites/{$this->spiritual->id}/edit")->assertOk()->assertSee('Short name for links')->assertSee('Brand colour');
        $this->get('/admin/sites')->assertOk()->assertSee('Also shows');
    }
}
