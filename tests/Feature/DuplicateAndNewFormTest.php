<?php

namespace Tests\Feature;

use App\Filament\Resources\Forms\Pages\CreateForm;
use App\Filament\Resources\Forms\Pages\ListForms;
use App\Models\Form;
use App\Models\ReportGuide;
use App\Models\Site;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Forms first (Martin, 2026-12-18): new forms start blank or as a copy, and any form can be duplicated. */
class DuplicateAndNewFormTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    private Site $other;

    protected function setUp(): void
    {
        parent::setUp();
        $ws = Workspace::main()->id;
        $this->site = Site::create(['workspace_id' => $ws, 'name' => 'martinpavion.com', 'domains' => 'martinpavion.com']);
        $this->other = Site::create(['workspace_id' => $ws, 'name' => 'spiritualjourneywork.com', 'domains' => 'spiritualjourneywork.com']);
    }

    public function test_duplicate_copies_questions_and_settings_but_not_entries_or_secrets(): void
    {
        $form = $this->makeForm(['site_id' => $this->site->id, 'look' => 'sketch', 'scoring' => null]);
        $form->sites()->sync([$this->other->id]);
        $form->publish($this->admin());
        $form->entries()->create(['token' => str_repeat('a', 40)]);
        ReportGuide::create(['workspace_id' => $form->workspace_id, 'form_id' => $form->id, 'active' => true, 'guide' => 'Be kind.']);

        $copy = $form->fresh()->duplicate();

        $this->assertNotSame($form->id, $copy->id);
        $this->assertSame('Copy of Quote', $copy->name);
        $this->assertNotSame($form->slug, $copy->slug);
        $this->assertSame($form->steps, $copy->steps);
        $this->assertSame('sketch', $copy->look);
        $this->assertSame($this->site->id, $copy->site_id);
        $this->assertSame([$this->other->id], $copy->sites()->pluck('sites.id')->all());
        $this->assertFalse($copy->isPublished(), 'A copy is a draft until published.');
        $this->assertSame(0, $copy->entries()->count());
        $this->assertNotSame($form->webhook_secret, $copy->webhook_secret);
        $this->assertFalse($copy->reportGuide->active, 'The copied report guide starts switched off.');
        $this->assertSame('Be kind.', $copy->reportGuide->guide);
    }

    public function test_the_forms_list_duplicates_and_opens_the_copy(): void
    {
        $form = $this->makeForm(['site_id' => $this->site->id]);
        $this->actingAs($this->admin());

        Livewire::test(ListForms::class)
            ->callTableAction('duplicate', $form, ['name' => 'ADHD for SJW'])
            ->assertHasNoTableActionErrors();

        $copy = Form::where('name', 'ADHD for SJW')->firstOrFail();
        $this->assertSame($form->steps, $copy->steps);
    }

    public function test_a_new_form_starts_blank(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(CreateForm::class)
            ->fillForm(['name' => 'Stress check', 'site_id' => $this->site->id, 'start' => 'blank'])
            ->call('create')->assertHasNoFormErrors();

        $form = Form::where('name', 'Stress check')->firstOrFail();
        $this->assertCount(1, $form->steps);
        $this->assertSame('first_name', $form->steps[0]['fields'][0]['key']);
        $this->assertFalse($form->isPublished());
    }

    public function test_a_new_form_can_start_as_a_copy_on_another_website(): void
    {
        $source = $this->makeForm(['site_id' => $this->site->id]);
        $source->sites()->sync([$this->other->id]);
        $this->actingAs($this->admin());

        Livewire::test(CreateForm::class)
            ->fillForm(['name' => 'SJW quote', 'site_id' => $this->other->id, 'start' => 'copy', 'copy_of' => $source->id])
            ->call('create')->assertHasNoFormErrors();

        $copy = Form::where('name', 'SJW quote')->firstOrFail();
        $this->assertSame($source->steps, $copy->steps);
        $this->assertSame($this->other->id, $copy->site_id);
        $this->assertSame([], $copy->sites()->pluck('sites.id')->all(), 'The main website is not listed again as an extra one.');
    }

    public function test_the_create_page_no_longer_offers_templates(): void
    {
        $this->actingAs($this->admin());
        $this->get('/admin/forms/create')->assertOk()->assertSee('A blank form')->assertDontSee('Utility bills comparison');
    }

    public function test_the_quiz_migration_makes_draft_forms_once_and_skips_existing_ones(): void
    {
        $migration = require database_path('migrations/2026_12_18_000400_quizzes_as_forms.php');
        $this->makeForm(['site_id' => $this->site->id, 'name' => 'My ADHD self-assessment']);

        $migration->up();
        $migration->up();

        $this->assertSame(1, Form::where('name', 'like', '%ADHD%')->count(), 'Martin\'s own ADHD form is kept and not doubled.');
        $blocks = Form::where('name', 'Blocks to Success quiz')->get();
        $this->assertCount(1, $blocks);
        $this->assertSame($this->site->id, $blocks[0]->site_id);
        $this->assertFalse($blocks[0]->isPublished());
        $this->assertNotEmpty($blocks[0]->steps);
    }
}
