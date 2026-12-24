<?php

namespace Tests\Feature;

use App\Filament\Resources\LandingPages\Pages\CreateLandingPage;
use App\Filament\Resources\LandingPages\Pages\EditLandingPage;
use App\Models\Entry;
use App\Models\Form;
use App\Models\LandingPage;
use App\Models\Site;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Landing pages, and YEUK Marketing's key, which drafts forms and pages and reads totals but never answers. */
class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    private function content(array $over = []): array
    {
        return $over + ['headline' => 'What holds you back?', 'subhead' => 'Seven questions.', 'bullets' => ['Your result at once'], 'cta' => 'Take the quiz',
            'faq' => [['q' => 'Is it free?', 'a' => 'Yes.']], 'disclaimer' => 'This is a reflection, not a diagnosis.'];
    }

    private function page(array $content = [], array $form = []): LandingPage
    {
        return LandingPage::create(['form_id' => $this->makeForm($form + ['category' => 'self_assessment'])->id, 'content' => $this->content($content)]);
    }

    private function planner(): static
    {
        return $this->withToken(Workspace::main()->newPlannerKey());
    }

    public function test_only_the_published_copy_of_a_live_form_is_shown(): void
    {
        $page = $this->page();
        $url = "/f/{$page->form->slug}/about";
        $this->get($url)->assertNotFound();

        $page->publish();
        $page->update(['content' => $this->content(['headline' => 'Half finished'])]);
        $this->assertTrue($page->hasUnpublishedChanges());
        $this->get($url)->assertOk()->assertSee('What holds you back?')->assertSee('Take the quiz')->assertSee('not a diagnosis')->assertDontSee('Half finished');

        $page->form->update(['active' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_a_visit_is_not_a_start_and_the_link_keeps_its_campaign_tags(): void
    {
        $page = $this->page();
        $page->publish();
        $this->get("/f/{$page->form->slug}/about?utm_campaign=blocks&utm_source=linkedin")->assertOk()
            ->assertSee("/f/{$page->form->slug}?utm_campaign=blocks&amp;utm_source=linkedin", false);
        $this->assertSame(0, Entry::count());
    }

    public function test_words_are_escaped_and_unsafe_picture_addresses_dropped(): void
    {
        $page = $this->page(['headline' => '<script>alert(1)</script>', 'image_url' => 'javascript:alert(1)']);
        $page->publish();
        $this->get("/f/{$page->form->slug}/about")->assertOk()->assertDontSee('<script>alert(1)', false)->assertDontSee('javascript:alert', false);
        $this->assertSame('', $page->published['image_url']);
    }

    public function test_it_takes_the_look_of_the_website_in_the_link(): void
    {
        $page = $this->page();
        $ws = Workspace::main()->id;
        $main = Site::create(['workspace_id' => $ws, 'name' => 'martinpavion.com', 'domains' => 'martinpavion.com', 'brand_colour' => '#112233']);
        $other = Site::create(['workspace_id' => $ws, 'name' => 'Spiritual Journeywork', 'domains' => 'spiritualjourneywork.com', 'brand_colour' => '#445566']);
        $page->form->update(['site_id' => $main->id]);
        $page->form->sites()->attach($other);
        $page->publish();
        $this->get("/f/{$page->form->slug}/about")->assertSee('--brand: #112233', false);
        $this->get("/f/{$page->form->slug}/about?site={$other->slug}")->assertSee('--brand: #445566', false)->assertSee('Spiritual Journeywork');
    }

    public function test_it_says_what_stops_a_page_going_live(): void
    {
        $this->assertSame([], $this->page()->problems());
        $this->assertStringContainsString('disclaimer', $this->page(['disclaimer' => ''])->problems()[0]);
        $this->assertStringContainsString('note to you', $this->page(['bullets' => ['[ADD: what they get]']])->problems()[0]);
        $noted = $this->page([], ['scoring' => ['results' => [['title' => 'A', 'text' => 'MARTIN: put the link to the MP3 here.', 'always' => true]]]]);
        $this->assertStringContainsString('live form still has a note', $noted->problems()[0]);
        $draft = LandingPage::create(['form_id' => Form::create(['name' => 'New', 'headline' => 'New'])->id, 'content' => $this->content()]);
        $this->assertStringContainsString('Publish the form first', $draft->problems()[0]);
    }

    public function test_martin_edits_previews_and_publishes_in_the_admin(): void
    {
        $page = $this->page();
        $this->actingAs($this->admin());
        $this->get('/admin/landing-pages')->assertOk()->assertSee('Draft');
        $this->get("/admin/landing-pages/{$page->id}/edit")->assertOk();
        $this->get("/admin/page-preview/{$page->id}")->assertOk()->assertSee('Preview of the draft');

        $edit = Livewire::test(EditLandingPage::class, ['record' => $page->id]);
        $this->assertSame('Your result at once', collect($edit->get('data.content.bullets'))->first()['text']);
        $edit->set('data.content.disclaimer', '')->callAction('publish');
        $this->assertFalse($page->fresh()->isPublished());
        $edit->set('data.content.disclaimer', 'Not a diagnosis.')->set('data.content.headline', 'New words')->callAction('publish');
        $page->refresh();
        $this->assertTrue($page->isLive());
        $this->assertSame('New words', $page->published['headline']);
        $this->assertSame(['Your result at once'], $page->published['bullets']);
        $edit->callAction('unpublish');
        $this->assertFalse($page->fresh()->isPublished());
    }

    public function test_a_page_can_be_made_by_hand(): void
    {
        $form = $this->makeForm();
        $this->actingAs($this->admin());
        Livewire::test(CreateLandingPage::class)->fillForm(['form_id' => $form->id, 'content.headline' => 'By hand'])->call('create')->assertHasNoFormErrors();
        $this->assertSame('By hand', $form->landingPage->content['headline']);
    }

    public function test_previews_are_for_this_workspaces_admins_only(): void
    {
        $page = $this->page();
        $this->get("/admin/page-preview/{$page->id}")->assertRedirect();
        $other = User::create(['name' => 'Other', 'email' => 'o@example.test', 'password' => 'secret-password-1', 'is_admin' => true,
            'workspace_id' => Workspace::create(['name' => 'Someone else'])->id]);
        $this->actingAs($other)->get("/admin/page-preview/{$page->id}")->assertForbidden();
        $this->get("/admin/landing-pages/{$page->id}/edit")->assertNotFound();
    }

    public function test_yeuk_drafts_a_form_and_its_page_and_cannot_publish(): void
    {
        $api = $this->planner();
        $steps = [['fields' => [
            ['key' => 'mood', 'type' => 'radio', 'label' => 'How are you?', 'options' => [['value' => 'a', 'label' => 'Well'], ['value' => 'b', 'label' => 'Not well']]],
            ['key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true],
            ['key' => 'newsletter', 'type' => 'checkbox', 'label' => 'Newsletter', 'options' => [['value' => 'yes', 'label' => 'Send me the newsletter.']]],
        ]]];
        $slug = $api->postJson('/api/v1/planner/forms', ['name' => 'Mood check', 'category' => 'self_assessment', 'steps' => $steps])
            ->assertCreated()->assertJsonPath('state', 'draft')->assertJsonPath('made_by_ai', 'yeuk')->json('slug');
        $form = Form::firstWhere('slug', $slug);
        $this->assertSame('newsletter', $form->reportGuide->newsletter_field);
        $this->assertFalse($form->reportGuide->active);

        $api->putJson("/api/v1/planner/forms/{$slug}/page", $this->content(['published' => ['headline' => 'x']]))->assertCreated()->assertJsonPath('live', false)->assertJsonPath('url', null);
        $api->putJson("/api/v1/planner/forms/{$slug}/page", $this->content(['headline' => 'Second go']))->assertOk();
        $this->assertSame(1, LandingPage::count());
        $this->assertFalse($form->landingPage->isPublished());

        $form->publish();
        $form->landingPage->publish();
        $api->getJson("/api/v1/planner/forms/{$slug}")->assertOk()->assertJsonPath('page.live', true)
            ->assertJsonPath('page.url', $form->landingPage->url())->assertJsonPath('page.content.headline', 'Second go');
    }

    public function test_yeuk_lists_quizzes_and_nothing_else(): void
    {
        $page = $this->page([], ['name' => 'Blocks quiz']);
        $page->publish();
        $this->makeForm(['name' => 'Client intake', 'category' => 'administrative']);
        $other = $this->makeForm(['name' => 'Another workspace', 'category' => 'self_assessment']);
        $other->update(['workspace_id' => Workspace::create(['name' => 'Someone else'])->id]);
        Entry::create(['form_id' => $page->form_id, 'status' => 'completed', 'answers' => ['first_name' => 'Ann'], 'email' => 'ann@example.test']);

        $this->getJson('/api/v1/planner/forms')->assertUnauthorized();
        $res = $this->planner()->getJson('/api/v1/planner/forms?category=administrative')->assertOk();
        $this->assertSame(['Blocks quiz'], array_column($res->json('forms'), 'name'));
        $res->assertJsonPath('forms.0.page.live', true)->assertJsonPath('forms.0.link', $page->form->publicUrl())->assertJsonPath('forms.0.completed', 1);
        $this->assertStringNotContainsStringIgnoringCase('ann@', $res->getContent());
        $this->assertSame([], $this->getJson('/api/v1/planner/forms?site=not-a-site')->assertOk()->json('forms'));
    }

    public function test_yeuk_reads_totals_per_campaign_and_never_people(): void
    {
        $form = $this->makeForm();
        $form->reportGuide()->create(['workspace_id' => $form->workspace_id, 'newsletter_field' => 'consent']);
        $add = fn (string $status, array $answers, array $meta) => Entry::create(['form_id' => $form->id, 'form_version_id' => $form->published_version_id,
            'status' => $status, 'answers' => $answers, 'meta' => $meta, 'email' => 'ann@example.test']);
        $li = ['utm_campaign' => 'blocks', 'utm_source' => 'linkedin', 'utm_medium' => 'social'];
        $add('opened', [], $li);
        $add('completed', ['first_name' => 'Ann', 'consent' => ['yes']], $li);
        $add('completed', ['first_name' => 'Ann'], $li);
        $add('completed', [], []);

        $res = $this->planner()->getJson("/api/v1/planner/forms/{$form->slug}/totals?campaign=blocks")->assertOk();
        $this->assertSame([['campaign' => 'blocks', 'source' => 'linkedin', 'medium' => 'social', 'started' => 3, 'finished' => 2, 'signups' => 1]], $res->json('totals'));
        $this->assertStringNotContainsStringIgnoringCase('ann', $res->getContent());
        $this->assertCount(2, $this->getJson("/api/v1/planner/forms/{$form->slug}/totals")->json('totals'));
    }

    public function test_yeuk_reads_which_link_brought_an_enquiry_and_never_who(): void
    {
        $site = Site::create(['workspace_id' => Workspace::main()->id, 'name' => 'Example', 'domains' => 'example.test', 'slug' => 'example-test']);
        $other = Site::create(['workspace_id' => Workspace::main()->id, 'name' => 'Other', 'domains' => 'other.test', 'slug' => 'other-test']);
        $contact = $this->makeForm(['name' => 'Contact', 'category' => 'administrative', 'site_id' => $site->id]);
        $quiz = $this->makeForm(['name' => 'Quiz', 'category' => 'self_assessment', 'site_id' => $site->id]);
        $quiz->reportGuide()->create(['workspace_id' => $quiz->workspace_id, 'newsletter_field' => 'consent']);
        $private = $this->makeForm(['name' => 'Health', 'site_id' => $site->id, 'private_answers' => true]);
        $post = ['utm_source' => 'linkedin', 'utm_medium' => 'social', 'utm_content' => 'post-12'];
        $add = fn (Form $f, array $meta, array $over = []) => Entry::create($over + ['form_id' => $f->id, 'form_version_id' => $f->published_version_id, 'status' => 'completed',
            'completed_at' => now(), 'answers' => ['first_name' => 'Ann'], 'meta' => $meta, 'email' => 'ann@example.test']);
        $first = $add($contact, $post);
        $odd = $add($contact, ['utm_source' => 'email', 'utm_content' => 'ann@example.test'], ['status' => 'awaiting_documents', 'site_id' => $site->id]);
        $joined = $add($quiz, $post, ['answers' => ['consent' => ['yes']]]);
        $add($quiz, $post);
        $add($contact, []);
        $add($contact, $post, ['status' => 'started', 'completed_at' => null]);
        $add($contact, $post, ['completed_at' => now()->subDays(100)]);
        $add($contact, $post, ['site_id' => $other->id]);
        $add($private, $post);

        $this->getJson('/api/v1/planner/enquiries?site=example-test')->assertUnauthorized();
        $res = $this->planner()->getJson('/api/v1/planner/enquiries?site=example-test&since=2020-01-01')->assertOk();
        $this->assertSame([$first->id, $odd->id, $joined->id], array_column($res->json('enquiries'), 'id'));
        $this->assertSame(['enquiry', 'enquiry', 'signup'], array_column($res->json('enquiries'), 'kind'));
        $res->assertJsonPath('enquiries.0.content', 'post-12')->assertJsonPath('enquiries.0.source', 'linkedin')->assertJsonPath('enquiries.1.content', '');
        $this->assertStringNotContainsStringIgnoringCase('ann', $res->getContent());
        $this->getJson('/api/v1/planner/enquiries')->assertUnprocessable();
        $this->getJson('/api/v1/planner/enquiries?site=not-a-site')->assertNotFound();
    }

    public function test_each_key_opens_only_its_own_door(): void
    {
        $form = $this->makeForm();
        $entry = Entry::create(['form_id' => $form->id, 'status' => 'completed', 'answers' => ['first_name' => 'Ann']]);
        $planner = Workspace::main()->newPlannerKey();
        $brain = Workspace::main()->newBrainKey();
        foreach (["/api/v1/brain/entries/{$entry->id}", "/api/v1/brain/forms/{$form->slug}/entries", "/api/v1/entries/{$entry->id}"] as $url) {
            $this->withToken($planner)->getJson($url)->assertUnauthorized();
        }
        $this->withToken($brain)->getJson('/api/v1/planner/format')->assertUnauthorized();
        $this->withToken($planner)->getJson("/api/v1/planner/forms/{$form->slug}/entries")->assertNotFound();
    }
}
