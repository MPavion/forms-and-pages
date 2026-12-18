<?php

namespace Tests\Feature;

use App\Filament\Resources\Forms\Pages\ListForms;
use App\Models\Form;
use App\Models\Site;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Forms\FormSchema;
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
}
