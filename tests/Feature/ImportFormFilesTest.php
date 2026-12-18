<?php

namespace Tests\Feature;

use App\Filament\Resources\Forms\Pages\ListForms;
use App\Models\Form;
use App\Models\Site;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Forms\FormSchema;
use App\Services\Forms\FormScoring;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ImportFormFilesTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $ws = Workspace::main();
        $this->site = Site::create(['workspace_id' => $ws->id, 'name' => 'martinpavion.com', 'domains' => "martinpavion.com\nwww.martinpavion.com"]);
        Site::create(['workspace_id' => $ws->id, 'name' => 'Cut My Utility Bills', 'domains' => 'cutmyutilitybills.com']);
    }

    private function file(array $data): string
    {
        $path = sys_get_temp_dir().'/form-file-'.uniqid().'.json';
        file_put_contents($path, json_encode($data));

        return $path;
    }

    public function test_a_file_becomes_an_unpublished_draft_under_its_website(): void
    {
        $path = $this->file(['name' => 'Contact me', 'slug' => 'contact', 'website' => 'www.martinpavion.com', 'headline' => 'Contact me',
            'source' => ['plugin' => 'Fluent Forms', 'id' => 6], 'steps' => [['title' => 'Contact', 'fields' => [
                ['key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                ['key' => 'subject', 'type' => 'dropdown', 'label' => 'Subject', 'options' => [['value' => 'Coaching', 'label' => 'Coaching']]],
            ]]]]);

        $this->artisan('forms:import-files', ['paths' => [$path]])->assertSuccessful();

        $form = Form::where('slug', 'contact')->firstOrFail();
        $this->assertSame($this->site->id, $form->site_id);
        $this->assertFalse($form->isPublished());
        $this->assertSame('fluentforms:6', $form->imported_from);
        $this->assertSame(['email', 'subject'], array_column($form->steps[0]['fields'], 'key'));
    }

    public function test_running_it_again_leaves_the_form_alone(): void
    {
        $path = $this->file(['name' => 'A', 'slug' => 'contact', 'website' => 'martinpavion.com',
            'steps' => [['title' => 'A', 'fields' => [['key' => 'email', 'type' => 'email', 'label' => 'Email']]]]]);
        $this->artisan('forms:import-files', ['paths' => [$path]])->assertSuccessful();
        Form::where('slug', 'contact')->update(['name' => 'Edited by Martin']);

        $this->artisan('forms:import-files', ['paths' => [$path]])->expectsOutputToContain('already here')->assertSuccessful();

        $this->assertSame(1, Form::count());
        $this->assertSame('Edited by Martin', Form::first()->name);
    }

    public function test_it_warns_about_what_our_format_cannot_hold(): void
    {
        $path = $this->file(['name' => 'Intake', 'slug' => 'intake', 'website' => 'martinpavion.com', 'steps' => [['title' => 'A', 'fields' => [
            ['key' => 'service_id', 'type' => 'payment', 'label' => 'Service id'], // a type we don't have (hidden fields exist since update 10)
            ['key' => 'goals', 'type' => 'textarea', 'label' => 'Goals', 'visible_if' => ['field' => 'service_id', 'equals' => '11']],
        ]]]]);

        $this->artisan('forms:import-files', ['paths' => [$path]])
            ->expectsOutputToContain('question "Service id" (payment) could not be kept')
            ->expectsOutputToContain('show-only-if rule on "Goals" could not be kept')
            ->assertSuccessful();
    }

    public function test_an_unknown_website_is_skipped_and_dry_run_makes_nothing(): void
    {
        $nowhere = $this->file(['name' => 'X', 'slug' => 'x', 'website' => 'example.org', 'steps' => []]);
        $this->artisan('forms:import-files', ['paths' => [$nowhere]])->expectsOutputToContain('no website called')->assertFailed();

        $ok = $this->file(['name' => 'Y', 'slug' => 'y', 'website' => 'martinpavion.com',
            'steps' => [['title' => 'A', 'fields' => [['key' => 'email', 'type' => 'email', 'label' => 'Email']]]]]);
        $this->artisan('forms:import-files', ['paths' => [$ok], '--dry-run' => true])->expectsOutputToContain('would be made')->assertSuccessful();

        $this->assertSame(0, Form::count());
    }

    /** The copies of Martin's WordPress forms all load, lose nothing to FormSchema::clean(), and their rules point at real questions. */
    public function test_the_wordpress_copies_load_whole(): void
    {
        $files = glob(database_path('imports/wordpress/*.json'));
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $data = json_decode(file_get_contents($file), true);
            $clean = FormSchema::clean($data['steps']);
            $this->assertSame(
                array_sum(array_map(fn ($s) => count($s['fields']), $data['steps'])),
                array_sum(array_map(fn ($s) => count($s['fields']), $clean)),
                basename($file).' lost questions when cleaned'
            );
            $options = fn ($steps) => array_sum(array_map(fn ($f) => count($f['options'] ?? []), array_merge(...array_map(fn ($s) => $s['fields'], $steps))));
            $this->assertSame($options($data['steps']), $options($clean), basename($file).' lost answer options');
            $widths = fn ($steps) => count(array_filter(array_merge(...array_map(fn ($s) => $s['fields'], $steps)), fn ($f) => isset($f['width'])));
            $this->assertSame($widths($data['steps']), $widths($clean), basename($file).' lost question widths');
            $rules = fn ($steps) => count(array_filter(array_merge(...array_map(fn ($s) => $s['fields'], $steps)), fn ($f) => isset($f['visible_if'])));
            $this->assertSame($rules($data['steps']), $rules($clean), basename($file).' lost show-only-if rules');
        }

        $this->artisan('forms:import-files')->assertSuccessful();
        $this->assertSame(count($files), Form::count());
        $this->assertNotNull(Form::where('slug', 'adhd-self-assessment')->first()->scoring);
    }

    public function test_the_forms_list_has_a_button_per_website_and_a_type_filter(): void
    {
        $this->artisan('forms:import-files')->assertSuccessful();
        $cmub = Site::where('name', 'Cut My Utility Bills')->first();
        $this->actingAs(User::factory()->create(['is_admin' => true, 'workspace_id' => Workspace::main()->id]));
        [$quiz, $contact, $quote] = [Form::where('slug', 'adhd-self-assessment')->first(), Form::where('slug', 'contact')->first(), Form::where('slug', 'cmub-business-quote')->first()];

        $this->assertSame('self_assessment', $quiz->category);
        $this->assertSame('administrative', $contact->category);

        Livewire::test(ListForms::class)->assertSee('All websites')->assertSee('martinpavion.com')->assertSee('Cut My Utility Bills')
            ->set('activeTab', 'site-'.$cmub->id)
            ->assertCanSeeTableRecords([$quote])->assertCanNotSeeTableRecords([$quiz, $contact]);

        Livewire::test(ListForms::class)->filterTable('category', ['self_assessment'])
            ->assertCanSeeTableRecords([$quiz])->assertCanNotSeeTableRecords([$contact, $quote]);
    }

    public function test_button_wording_comes_from_the_file(): void
    {
        $new = $this->file(['name' => 'A', 'slug' => 'a', 'website' => 'martinpavion.com', 'button_texts' => ['submit' => 'Get My Results', 'next' => 'Next →', 'colour' => 'red'],
            'steps' => [['title' => 'A', 'fields' => [['key' => 'email', 'type' => 'email', 'label' => 'Email']]]]]);
        $old = $this->file(['name' => 'B', 'slug' => 'b', 'website' => 'martinpavion.com', 'submit_text' => 'Subscribe',
            'steps' => [['title' => 'B', 'fields' => [['key' => 'email', 'type' => 'email', 'label' => 'Email']]]]]);

        $this->artisan('forms:import-files', ['paths' => [$new, $old]])->assertSuccessful();

        $this->assertSame(['submit' => 'Get My Results', 'next' => 'Next →'], Form::where('slug', 'a')->first()->button_texts);
        $this->assertSame(['submit' => 'Subscribe'], Form::where('slug', 'b')->first()->button_texts);
    }

    public function test_refresh_updates_untouched_drafts_only(): void
    {
        $file = fn (string $label) => $this->file(['name' => 'Survey', 'slug' => 'survey', 'website' => 'martinpavion.com', 'source' => ['plugin' => 'Fluent Forms', 'id' => 35],
            'steps' => [['title' => 'A', 'fields' => [['key' => 'email', 'type' => 'email', 'label' => $label]]]]]);
        $this->artisan('forms:import-files', ['paths' => [$file('Old')]])->assertSuccessful();

        $this->artisan('forms:import-files', ['paths' => [$file('New')], '--refresh' => true])->expectsOutputToContain('refreshed')->assertSuccessful();
        $this->assertSame('New', Form::first()->steps[0]['fields'][0]['label']);

        // A second refresh still works: the form still counts as untouched.
        $this->artisan('forms:import-files', ['paths' => [$file('Newer')], '--refresh' => true])->expectsOutputToContain('refreshed')->assertSuccessful();
        $this->assertSame('Newer', Form::first()->steps[0]['fields'][0]['label']);

        // Once Martin edits it, the file no longer wins.
        $this->travel(1)->minutes();
        Form::first()->update(['name' => 'Edited by Martin']);
        $this->artisan('forms:import-files', ['paths' => [$file('Newest')], '--refresh' => true])->expectsOutputToContain('already here')->assertSuccessful();
        $this->assertSame('Newer', Form::first()->steps[0]['fields'][0]['label']);
        $this->assertSame('Edited by Martin', Form::first()->name);
    }

    public function test_the_survey_and_stress_quiz_copies_work(): void
    {
        $this->artisan('forms:import-files')->assertSuccessful();

        $survey = Form::where('slug', 'grounded-happiness-survey')->firstOrFail();
        $fields = collect($survey->steps)->flatMap(fn ($s) => $s['fields'])->keyBy('key');
        $this->assertSame('hidden', $fields['src']['type']);
        $this->assertSame(['field' => 'other_idea', 'contains' => 'yes'], $fields['other_idea_details']['visible_if']);
        $this->assertSame('rating', $fields['perma_p']['type']);
        $this->assertSame('https://groundedhappiness.org.uk/thank-you/', $survey->redirect_url);

        $stress = Form::where('slug', 'stress-illness-assessment')->firstOrFail();
        $this->assertSame('self_assessment', $stress->category);
        $points = collect($stress->steps)->flatMap(fn ($s) => $s['fields'])->flatMap(fn ($f) => $f['options'] ?? [])->sum(fn ($o) => $o['score'] ?? 0);
        $this->assertSame(1429, $points);
        $fields = collect($stress->steps)->flatMap(fn ($s) => $s['fields'])->all();
        $risk = fn (array $answers) => collect(FormScoring::results(FormScoring::clean($stress->scoring), $fields, $answers)['results'] ?? [])->pluck('title')->all();
        $this->assertSame(['Your Result: High Stress Risk'], $risk(['srss_personal_loss' => ['death_of_spouse', 'divorce', 'death_of_family_member', 'death_of_friend'], 'srss_work' => ['dismissed_from_work']]));
        $this->assertSame(['Your Result: Moderate Stress Risk'], $risk(['srss_personal_loss' => ['death_of_spouse', 'divorce']]));
        $this->assertSame(['Your Result: Minor Stress Risk'], $risk(['srss_transitions' => ['vacation']]));

        $intake = collect(Form::where('slug', 'guided-hypnosis-intake')->first()->steps)->flatMap(fn ($s) => $s['fields'])->keyBy('key');
        $this->assertSame('country', $intake['address_country']['type']);
        $this->assertCount(107, $intake['dropdown_2']['options']);
        $this->assertSame('url', $intake['service_id']['value_from']);
    }
}
