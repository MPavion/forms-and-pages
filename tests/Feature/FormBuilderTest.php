<?php

namespace Tests\Feature;

use App\Filament\Resources\Forms\Pages\BuildForm;
use App\Filament\Resources\Forms\Pages\CreateForm;
use App\Models\Form;
use App\Models\Site;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Forms\FormBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FormBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_builder_opens_with_the_draft_and_its_settings(): void
    {
        $form = $this->makeForm();
        $form->update(['site_id' => Site::create(['workspace_id' => $form->workspace_id, 'name' => 'martinpavion.com', 'domains' => 'martinpavion.com'])->id]);
        $this->actingAs($this->admin());

        $this->get("/admin/forms/{$form->id}/build")->assertOk()
            ->assertSee('fap-builder-config', false)->assertSee('Compact view')->assertSee('martinpavion.com')
            ->assertSee('/admin/builder-assets/form-builder.js', false)->assertSee('/admin/builder-assets/sortable.js', false);

        $config = Livewire::test(BuildForm::class, ['record' => $form->id])->instance()->builderConfig();
        $this->assertSame($form->steps, $config['steps']);
        $this->assertSame(['first_name', 'email', 'bill', 'consent'], $config['lockedKeys'], 'Keys people have answered under are protected.');
        $this->assertArrayHasKey('Choices', $config['groups']);
        $this->assertFalse($config['unpublished']);
    }

    public function test_the_builder_is_for_admins_of_the_form_s_workspace_only(): void
    {
        $form = $this->makeForm();
        $this->get("/admin/forms/{$form->id}/build")->assertRedirect('/admin/login');

        $other = User::create(['name' => 'Other', 'email' => 'o@example.test', 'password' => 'secret-password-1', 'is_admin' => true,
            'workspace_id' => Workspace::create(['name' => 'Someone else'])->id]);
        $this->actingAs($other)->get("/admin/forms/{$form->id}/build")->assertNotFound();
        $this->actingAs($other)->get("/admin/form-preview/{$form->id}")->assertForbidden();
    }

    public function test_saving_from_the_builder_updates_the_draft_only(): void
    {
        $form = $this->makeForm();
        $this->actingAs($this->admin());
        $steps = $form->steps;
        $steps[0]['fields'][] = ['key' => 'how_often', 'type' => 'radio', 'label' => 'How often?', 'required' => true,
            'options' => [['value' => 'never', 'label' => 'Never', 'score' => 0], ['value' => 'often', 'label' => 'Often', 'score' => 2]]];

        $result = Livewire::test(BuildForm::class, ['record' => $form->id])->instance()->saveDraft(json_encode($steps));

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['unpublished']);
        $form->refresh();
        $this->assertSame('how_often', $form->steps[0]['fields'][2]['key']);
        $this->assertSame(2, $form->steps[0]['fields'][2]['options'][1]['score']);
        $this->assertCount(2, $form->liveSteps()[0]['fields'], 'People still answer the published copy.');
    }

    public function test_nothing_is_dropped_quietly_when_saving(): void
    {
        $form = $this->makeForm();
        $before = $form->steps;
        $cases = [
            'same key' => [['title' => 'A', 'fields' => [['key' => 'name', 'type' => 'text', 'label' => 'Name'], ['key' => 'name', 'type' => 'text', 'label' => 'Again']]]],
            'no options' => [['title' => 'A', 'fields' => [['key' => 'pick', 'type' => 'radio', 'label' => 'Pick', 'options' => []]]]],
            'same option twice' => [['title' => 'A', 'fields' => [['key' => 'pick', 'type' => 'radio', 'label' => 'Pick',
                'options' => [['value' => 'a', 'label' => 'A'], ['value' => 'a', 'label' => 'A again']]]]]],
            'rule about a later question' => [['title' => 'A', 'fields' => [
                ['key' => 'more', 'type' => 'text', 'label' => 'More', 'visible_if' => ['field' => 'pick', 'equals' => 'yes']],
                ['key' => 'pick', 'type' => 'yes_no', 'label' => 'Pick']]]],
            'grid without rows' => [['title' => 'A', 'fields' => [['key' => 'g', 'type' => 'grid', 'label' => 'Grid', 'options' => [['value' => 'x', 'label' => 'X']], 'rows' => []]]]],
            'empty' => [],
        ];
        foreach ($cases as $why => $steps) {
            $result = FormBuilder::save($form, $steps);
            $this->assertFalse($result['ok'], $why);
            $this->assertNotEmpty($result['problems'], $why);
        }
        $this->assertSame($before, $form->fresh()->steps, 'A refused save leaves the draft as it was.');

        $this->assertSame([], FormBuilder::problems($before));
        $this->assertSame(['pick', 'more'], FormBuilder::ruleFields(['any' => [['field' => 'pick', 'equals' => 'a'], ['field' => 'more', 'at_least' => 2]]]));
    }

    public function test_publishing_from_the_builder_makes_a_new_version(): void
    {
        $form = $this->makeForm();
        $this->actingAs($this->admin());
        $steps = $form->steps;
        $steps[0]['fields'][0]['label'] = 'Your first name';

        $result = Livewire::test(BuildForm::class, ['record' => $form->id])->instance()->publishDraft(json_encode($steps));

        $this->assertTrue($result['ok']);
        $this->assertSame(2, $result['version']);
        $this->assertFalse($form->fresh()->hasUnpublishedChanges());
        $this->assertSame('Your first name', $form->fresh()->liveSteps()[0]['fields'][0]['label']);
    }

    public function test_preview_shows_the_saved_draft_to_admins(): void
    {
        $form = $this->makeForm();
        $steps = $form->steps;
        $steps[0]['fields'][0]['label'] = 'Draft only question';
        $form->update(['steps' => $steps]);

        $this->get("/admin/form-preview/{$form->id}")->assertRedirect();
        $this->actingAs($this->admin())->get("/admin/form-preview/{$form->id}")->assertOk()
            ->assertSee('Preview')->assertSee('Draft only question')->assertSee('Fill with test answers')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
    }

    public function test_builder_files_are_served_from_a_fixed_list(): void
    {
        $this->get('/admin/builder-assets/form-builder.js')->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=utf-8');
        $this->get('/admin/builder-assets/sortable.js')->assertOk();
        $this->get('/admin/builder-assets/sketch.css')->assertOk();
        $this->get('/admin/builder-assets/admin-theme.css')->assertNotFound();
        $this->get('/admin/builder-assets/patrick-hand.woff2')->assertOk()->assertHeader('Content-Type', 'font/woff2');
        $this->get('/admin/builder-assets/.env')->assertNotFound();
        $this->get('/admin/builder-assets/app.php')->assertNotFound();
    }

    public function test_every_new_form_belongs_to_a_website_and_opens_in_the_builder(): void
    {
        $workspace = Workspace::main();
        $site = Site::create(['workspace_id' => $workspace->id, 'name' => 'spiritualjourneywork.com', 'domains' => 'spiritualjourneywork.com']);
        $this->actingAs($this->admin());

        Livewire::test(CreateForm::class)
            ->fillForm(['name' => 'No site', 'site_id' => null, 'template' => 'enquiry'])->call('create')
            ->assertHasFormErrors(['site_id' => 'required']);

        Livewire::test(CreateForm::class)
            ->assertSchemaStateSet(['site_id' => $site->id])
            ->fillForm(['name' => 'Journey intake', 'template' => 'enquiry'])->call('create')
            ->assertHasNoFormErrors()->assertRedirect();
        $form = Form::where('name', 'Journey intake')->firstOrFail();
        $this->assertSame($site->id, $form->site_id);

        $this->get('/admin/forms?filters[site_id][value]='.$site->id)->assertOk()->assertSee('Journey intake');
    }
}
