<?php

namespace Tests\Feature;

use App\Filament\Resources\Pages\Pages\BuildPage;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Models\Entry;
use App\Models\Form;
use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Pages\PagePictures;
use App\Services\Pages\PageSchema;
use App\Services\Pages\PageTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/** The page builder: the page format, publishing, the live page, templates, pictures and the admin screens. */
class PageBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function site(array $over = []): Site
    {
        return Site::create($over + ['workspace_id' => Workspace::main()->id, 'name' => 'martinpavion.com', 'domains' => 'martinpavion.com', 'brand_colour' => '#112233']);
    }

    private function page(array $sections, array $over = [], array $seo = []): Page
    {
        return Page::create($over + ['site_id' => ($over['site_id'] ?? null) ?: $this->site()->id, 'name' => 'Clarity call', 'content' => PageSchema::clean(['sections' => $sections, 'seo' => $seo])]);
    }

    private function hero(array $over = []): array
    {
        return $over + ['type' => 'hero', 'title' => 'Feel clear again', 'text' => 'Talk it through.'];
    }

    public function test_people_see_only_the_published_copy(): void
    {
        $page = $this->page([$this->hero()]);
        $this->assertSame('clarity-call', $page->slug);
        $this->get('/f/p/clarity-call')->assertNotFound();
        $page->publish();
        $this->assertFalse($page->fresh()->hasUnpublishedChanges());
        $page->update(['content' => PageSchema::clean(['sections' => [$this->hero(['title' => 'Half finished'])]])]);
        $this->assertTrue($page->fresh()->hasUnpublishedChanges());
        foreach (['/f/p/clarity-call', '/p/clarity-call'] as $url) {
            $this->get($url)->assertOk()->assertSee('<h1>Feel clear again</h1>', false)->assertSee('--brand:#112233', false)->assertDontSee('Half finished')->assertDontSee('data-edit', false);
        }
        $page->unpublish();
        $this->get('/f/p/clarity-call')->assertNotFound();
    }

    public function test_the_link_uses_the_short_address_only_when_the_server_is_ready(): void
    {
        $page = $this->page([$this->hero()]);
        $this->assertStringEndsWith('/f/p/clarity-call', $page->url());
        config(['forms.short_page_links' => true]);
        $this->assertStringEndsWith('/p/clarity-call', $page->url());
        $this->assertStringNotContainsString('/f/', $page->url());
    }

    public function test_nothing_unsafe_is_kept(): void
    {
        $c = PageSchema::clean(['sections' => [
            $this->hero(['title' => '<img src=x onerror=alert(1)>', 'text' => '<p onclick="x()">Hi <strong>you</strong> <a href="javascript:alert(1)">bad</a> <a href="https://ok.example/a">good</a></p><script>alert(1)</script><iframe src="https://evil.example"></iframe>',
                'button' => ['label' => 'Go', 'link' => 'javascript:alert(1)'], 'image' => ['src' => 'http://x.example/a.png" onload="y', 'alt' => 'x']]),
            ['type' => 'made_up', 'title' => 'x'], 'nonsense', ['type' => 'video', 'url' => 'data:text/html,x'],
        ]]);
        $this->assertCount(2, $c['sections']);
        $hero = $c['sections'][0];
        $this->assertSame('', $hero['button']['link']);
        $this->assertSame('', $hero['image']['src']);
        $this->assertStringContainsString('<strong>you</strong>', $hero['text']);
        $this->assertStringContainsString('https://ok.example/a', $hero['text']);
        foreach (['onclick', 'javascript', 'script', 'iframe'] as $bad) {
            $this->assertStringNotContainsString($bad, $hero['text']);
        }
        $page = $this->page($c['sections']);
        $page->publish();
        $this->get($page->url())->assertOk()->assertDontSee('<img src=x', false)->assertDontSee('javascript:alert', false);
    }

    public function test_cleaning_twice_changes_nothing(): void
    {
        foreach (array_keys(PageTemplates::options()) as $key) {
            $once = PageTemplates::make($key);
            $this->assertSame($once, PageSchema::clean($once), $key);
        }
        $rich = PageSchema::rich("It's <b>bold</b> & \"quoted\" £5\n\nSecond");
        $this->assertSame($rich, PageSchema::rich($rich));
        $this->assertSame('<p>One &amp; two</p><p>Three<br />four</p>', PageSchema::rich("One & two\n\nThree\nfour"));
        $this->assertSame('', PageSchema::rich('<p></p>'));
    }

    public function test_every_section_draws_in_every_layout_and_mode(): void
    {
        $form = $this->makeForm();
        $sections = [];
        foreach (PageSchema::SECTIONS as $type => $def) {
            foreach (array_keys($def['layouts'] ?? ['-' => '']) as $layout) {
                $sections[] = ['layout' => $layout, 'form' => $form->slug] + PageSchema::starter($type);
            }
        }
        $page = $this->page($sections);
        $page->publish();
        $html = $this->get($page->url())->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->actingAs($this->admin())->get('/admin/built-page-preview/'.$page->id)->assertOk();
        $drawn = Livewire::test(BuildPage::class, ['record' => $page->id])->instance()->drawSections(json_encode($page->content), array_column($page->content['sections'], 'id'));
        $this->assertCount(count($sections), $drawn['html']);
        $this->assertStringContainsString('data-edit="title"', implode('', $drawn['html']));
    }

    public function test_a_form_on_a_page_makes_no_entry_and_uses_the_websites_look(): void
    {
        $site = $this->site();
        $form = $this->makeForm(['site_id' => $site->id]);
        $page = $this->page([$this->hero(['button' => ['label' => 'Start', 'link' => 'form']]), ['type' => 'form', 'id' => 'theform1', 'form' => $form->slug, 'layout' => 'button', 'start' => 'Begin']], ['site_id' => $site->id]);
        $this->assertSame([], $page->problems());
        $page->publish();
        $this->get($page->url())->assertOk()->assertSee('href="#s-theform1"', false)->assertSee("data-form=\"/f/{$form->slug}/embed.js\"", false)
            ->assertSee('data-site="'.$site->slug.'"', false)->assertSee('Begin')->assertSee("/f/{$form->slug}/privacy", false);
        $this->assertSame(0, Entry::count());
        $form->update(['active' => false]);
        $this->get($page->url())->assertOk()->assertSee('closed at the moment')->assertDontSee('embed.js', false);
    }

    public function test_it_says_what_is_left_to_finish(): void
    {
        $text = fn (array $sections) => implode(' ', array_column($this->page($sections, ['slug' => 'p'.random_int(1, 99999999)])->problems(), 'text'));
        $this->assertStringContainsString('at least one section', $text([]));
        $this->assertStringContainsString('needs a headline', $text([['type' => 'note', 'text' => 'x']]));
        $this->assertStringContainsString('square brackets', $text([$this->hero(['title' => '[ADD: a headline]'])]));
        $this->assertStringContainsString('choose where', $text([$this->hero(['button' => ['label' => 'Go', 'link' => '']])]));
        $this->assertStringContainsString('no form on this page', $text([$this->hero(['button' => ['label' => 'Go', 'link' => 'form']])]));
        $this->assertStringContainsString('no booking link', $text([$this->hero(['button' => ['label' => 'Go', 'link' => 'booking']])]));
        $this->assertStringContainsString('describe the picture', $text([$this->hero(['image' => ['src' => 'https://x.example/a.png']])]));
        $this->assertStringContainsString('choose which form', $text([$this->hero(), ['type' => 'form']]));
        $this->assertStringContainsString('YouTube', $text([$this->hero(), ['type' => 'video', 'url' => 'https://example.com']]));
        $this->assertSame('', $text([$this->hero()]));
    }

    public function test_the_booking_link_is_a_website_setting_a_page_can_override(): void
    {
        $site = $this->site(['booking_url' => 'https://bookings.example/?service=2']);
        $sections = [$this->hero(['button' => ['label' => 'Book', 'link' => 'booking']]), ['type' => 'booking', 'title' => 'Pick a time', 'label' => 'See times']];
        $page = $this->page($sections, ['site_id' => $site->id]);
        $this->assertSame([], $page->problems());
        $page->publish();
        $this->assertSame(2, substr_count($this->get($page->url())->getContent(), 'href="https://bookings.example/?service=2"'));
        $sections[1]['url'] = 'https://other.example/';
        $page->update(['content' => PageSchema::clean(['sections' => $sections])]);
        $page->publish();
        $this->assertSame(2, substr_count($this->get($page->url())->getContent(), 'href="https://other.example/"'));
    }

    public function test_video_addresses(): void
    {
        foreach (['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=3', 'https://www.youtube.com/watch?t=3&v=dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ?si=x', 'https://youtube.com/shorts/dQw4w9WgXcQ'] as $u) {
            $this->assertStringStartsWith('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?', PageSchema::video($u)['src'] ?? '', $u);
        }
        $this->assertStringContainsString('/video/123456?', PageSchema::video('https://vimeo.com/123456')['src']);
        $this->assertStringContainsString('h=abc123', PageSchema::video('https://vimeo.com/123456/abc123')['src']);
        $this->assertSame('file', PageSchema::video('https://x.example/a.mp4')['kind']);
        $this->assertNull(PageSchema::video('https://evil.example/youtube.com/watch?v=dQw4w9WgXcQ'));
    }

    public function test_the_five_templates_start_as_drafts_that_cannot_go_live_unfinished(): void
    {
        $this->assertSame(['quiz', 'results', 'lead_magnet', 'thank_you', 'clarity_call'], array_keys(PageTemplates::options()));
        $site = $this->site(['booking_url' => 'https://bookings.example']);
        $form = $this->makeForm();
        $this->actingAs($this->admin());
        foreach (PageTemplates::options() as $key => $t) {
            Livewire::test(CreatePage::class)->fillForm(['name' => 'My '.$key, 'site_id' => $site->id, 'start' => $key] + (in_array($key, ['quiz', 'lead_magnet']) ? ['form' => $form->slug] : []))
                ->call('create')->assertHasNoFormErrors();
            $page = Page::latest('id')->first();
            $this->assertFalse($page->isPublished());
            $this->assertStringContainsString('square brackets', implode(' ', array_column($page->problems(), 'text')), $key);
            $this->assertStringNotContainsString('choose which form', implode(' ', array_column($page->problems(), 'text')), $key);
            $this->get('/admin/built-page-preview/'.$page->id)->assertOk();
        }
        $this->assertTrue(Page::firstWhere('name', 'My thank_you')->content['seo']['hidden']);
    }

    public function test_every_template_can_go_live_once_its_notes_are_filled_in(): void
    {
        $site = $this->site(['booking_url' => 'https://bookings.example.com/']);
        $form = Form::create(['workspace_id' => $site->workspace_id, 'site_id' => $site->id, 'name' => 'Quiz', 'headline' => 'Quiz', 'slug' => 'quiz', 'steps' => [['title' => 'One', 'fields' => [['key' => 'email', 'type' => 'email', 'label' => 'Email']]]]]);
        $form->publish();
        foreach (['quiz', 'results', 'lead_magnet', 'thank_you', 'clarity_call'] as $key) {
            $content = json_decode(preg_replace('/\[ADD:[^\]]*\]/', 'Real words', json_encode(PageTemplates::make($key, 'quiz'))), true);
            if ($key === 'thank_you') {
                $content['sections'][0]['button']['link'] = 'https://example.com/guide.pdf';
            }
            $page = Page::create(['site_id' => $site->id, 'name' => $key, 'content' => $content]);
            $this->assertSame([], $page->fresh()->problems(), $key);
            $page->publish();
            $this->get($page->url())->assertOk()->assertDontSee('[ADD', false);
        }
    }

    public function test_the_builder_saves_drafts_and_publishes_only_finished_pages(): void
    {
        $page = $this->page([$this->hero(['title' => '[ADD: headline]'])]);
        $other = $this->page([$this->hero()], ['site_id' => $page->site_id, 'name' => 'Taken']);
        $this->actingAs($this->admin());
        $this->get('/admin/pages')->assertOk()->assertSee('Clarity call');
        $this->get("/admin/pages/{$page->id}/build")->assertOk()->assertSee('fap-page-config', false);
        $build = Livewire::test(BuildPage::class, ['record' => $page->id])->instance();
        $send = fn (array $sections, array $meta = []) => json_encode(['sections' => $sections, 'seo' => [], 'meta' => $meta + ['name' => 'Renamed', 'slug' => 'new-address', 'site_id' => $page->site_id]]);

        $r = $build->publishDraft($send([$this->hero(['title' => '[ADD: headline]'])]));
        $this->assertFalse($r['live']);
        $this->assertFalse($page->fresh()->isPublished());
        $this->assertSame(['Renamed', 'new-address'], [$page->fresh()->name, $page->fresh()->slug]);

        $r = $build->publishDraft($send([$this->hero()], ['slug' => 'taken']));
        $this->assertFalse($r['live']);
        $this->assertStringContainsString('already has', $r['slugError']);
        $this->assertSame('new-address', $page->fresh()->slug);

        $r = $build->publishDraft($send([$this->hero()]));
        $this->assertTrue($r['live']);
        $this->get('/f/p/new-address')->assertOk();
        $this->assertFalse($build->saveDraft('not json')['ok']);
    }

    public function test_another_account_cannot_reach_a_page_or_use_its_website(): void
    {
        $page = $this->page([$this->hero()]);
        $theirs = Workspace::create(['name' => 'Someone else']);
        $theirSite = $this->site(['workspace_id' => $theirs->id, 'name' => 'theirs.example']);
        $this->actingAs($this->admin());
        $build = Livewire::test(BuildPage::class, ['record' => $page->id])->instance();
        $build->saveDraft(json_encode(['sections' => [$this->hero()], 'meta' => ['slug' => $page->slug, 'site_id' => $theirSite->id]]));
        $this->assertSame($page->site_id, $page->fresh()->site_id);

        $this->actingAs(User::create(['name' => 'B', 'email' => 'b@example.test', 'password' => 'secret-password-1', 'is_admin' => true, 'workspace_id' => $theirs->id]));
        $this->get('/admin/built-page-preview/'.$page->id)->assertForbidden();
        $this->get("/admin/pages/{$page->id}/build")->assertNotFound();
    }

    public function test_pictures_are_uploaded_made_smaller_and_served(): void
    {
        $this->post('/admin/page-pictures')->assertRedirect();
        $this->actingAs($this->admin());
        $url = $this->post('/admin/page-pictures', ['picture' => UploadedFile::fake()->image('me.jpg', 3000, 1500)])->assertOk()->json('url');
        $this->assertMatchesRegularExpression('#/f/page-pictures/\d+-[a-z0-9]{20}\.webp$#', $url);
        $path = PagePictures::path(basename($url, '.webp'));
        $this->assertSame([1600, 800], array_slice(getimagesize($path), 0, 2));
        $this->get(parse_url($url, PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertContains($url, PagePictures::choices(Workspace::main()->id));
        $this->assertNotContains($url, PagePictures::choices(999));
        unlink($path);
        $this->get('/f/page-pictures/nope.webp')->assertNotFound();
        $this->postJson('/admin/page-pictures', ['picture' => UploadedFile::fake()->create('x.svg', 4, 'image/svg+xml')])->assertStatus(422);
    }

    public function test_hidden_pages_and_search_details(): void
    {
        $page = $this->page([$this->hero(['image' => ['src' => 'https://x.example/a.png', 'alt' => 'A']])], [], ['title' => 'My title', 'description' => 'My words', 'hidden' => true]);
        $page->publish();
        $this->get($page->url())->assertHeader('X-Robots-Tag', 'noindex')->assertSee('<title>My title | martinpavion.com</title>', false)
            ->assertSee('content="My words"', false)->assertSee('og:image" content="https://x.example/a.png"', false);
        $page->update(['content' => ['seo' => ['hidden' => false]] + $page->content]);
        $page->publish();
        $this->get($page->url())->assertHeaderMissing('X-Robots-Tag')->assertDontSee('name="robots"', false);
    }

    public function test_pages_can_be_duplicated_deleted_and_listed_by_website(): void
    {
        $page = $this->page([$this->hero()]);
        $page->publish();
        $this->actingAs($this->admin());
        Livewire::test(ListPages::class)->assertCanSeeTableRecords([$page])->callTableAction('duplicate', $page, ['name' => 'Second']);
        $copy = Page::firstWhere('name', 'Second');
        $this->assertFalse($copy->isPublished());
        $this->assertSame($page->content, $copy->content);
        $this->assertSame('second', $copy->slug);
        Livewire::test(ListPages::class)->callTableAction('delete', $page);
        $this->get('/f/p/clarity-call')->assertNotFound();
        Livewire::test(BuildPage::class, ['record' => $copy->id])->assertOk();
    }
}
