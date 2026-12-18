<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Form;
use App\Models\Site;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Martin's brain reads forms and responses and makes drafts for any AI connected to it; it can never publish. */
class BrainApiTest extends TestCase
{
    use RefreshDatabase;

    private function key(): string
    {
        return Workspace::main()->newBrainKey();
    }

    private function steps(): array
    {
        return [['title' => 'How you feel', 'fields' => [
            ['key' => 'stress', 'type' => 'radio', 'label' => 'How stressed are you?', 'required' => true,
                'options' => [['value' => 'low', 'label' => 'Not much', 'score' => 1], ['value' => 'high', 'label' => 'Very', 'score' => 3]]],
            ['key' => 'email', 'type' => 'email', 'label' => 'Email'],
        ]]];
    }

    public function test_only_the_brain_key_works_not_the_leads_key(): void
    {
        $leads = Workspace::main()->newApiKey();
        $this->getJson('/api/v1/brain/forms')->assertUnauthorized();
        $this->withToken($leads)->getJson('/api/v1/brain/forms')->assertUnauthorized();
        $this->withToken($this->key())->getJson('/api/v1/brain/forms')->assertOk();
    }

    public function test_the_brain_makes_an_unpublished_draft_marked_as_made_by_ai(): void
    {
        $site = Site::create(['workspace_id' => Workspace::main()->id, 'name' => 'martinpavion.com', 'domains' => 'martinpavion.com']);
        $res = $this->withToken($this->key())->withHeader('X-Brain-Client', 'gemini')->postJson('/api/v1/brain/forms', [
            'name' => 'Stress check', 'steps' => $this->steps(), 'site' => $site->slug, 'category' => 'self_assessment',
            'scoring' => ['results' => [['min' => 0, 'max' => 2, 'title' => 'Calm', 'text' => 'You are fine.']]],
            'published_version_id' => 99, // ignored: the brain can never publish
        ]);

        $res->assertCreated()->assertJsonPath('state', 'draft')->assertJsonPath('made_by_ai', 'gemini')->assertJsonPath('site', $site->slug);
        $form = Form::where('slug', $res->json('slug'))->firstOrFail();
        $this->assertFalse($form->isPublished());
        $this->assertSame('self_assessment', $form->category);
        $this->assertSame('Calm', $form->scoring['results'][0]['title']);
        $this->assertStringContainsString('/admin/forms/', $res->json('admin_url'));
    }

    public function test_a_broken_form_is_refused_with_reasons(): void
    {
        $res = $this->withToken($this->key())->postJson('/api/v1/brain/forms', ['name' => 'Bad', 'steps' => [['fields' => [
            ['key' => 'a', 'type' => 'radio', 'label' => 'Pick', 'options' => []],
        ]]]]);
        $res->assertStatus(422)->assertJsonPath('problems.0', '"Pick" needs at least one option.');
        $this->assertSame(0, Form::count());
    }

    public function test_changes_go_to_the_draft_and_the_live_copy_stays(): void
    {
        $form = $this->makeForm();
        $live = $form->liveSteps();
        $steps = $form->steps;
        $steps[0]['fields'][0]['label'] = 'Your first name';
        unset($steps[1]);

        $res = $this->withToken($this->key())->patchJson("/api/v1/brain/forms/{$form->slug}", ['steps' => array_values($steps), 'headline' => 'New headline']);
        $res->assertOk()->assertJsonPath('state', 'live, draft changes waiting');
        $this->assertStringContainsString('bill, consent', $res->json('warnings.0'));

        $form->refresh();
        $this->assertSame('Your first name', $form->steps[0]['fields'][0]['label']);
        $this->assertSame($live, $form->liveSteps());
        $this->assertSame(1, $form->versions()->count());
    }

    public function test_it_lists_and_reads_forms_and_sets_marking_criteria(): void
    {
        $form = $this->makeForm();
        $key = $this->key();

        $this->withToken($key)->getJson('/api/v1/brain/forms?q=Quote')->assertOk()->assertJsonPath('forms.0.slug', $form->slug)->assertJsonPath('forms.0.state', 'live');
        $this->withToken($key)->getJson("/api/v1/brain/forms/{$form->slug}")->assertOk()->assertJsonPath('steps.0.fields.0.key', 'first_name')->assertJsonPath('live_version', 1);
        $this->withToken($key)->getJson('/api/v1/brain/format')->assertOk()->assertJsonPath('types.radio', 'Pick one');

        $this->withToken($key)->putJson("/api/v1/brain/forms/{$form->slug}/criteria", ['brain_items' => [12, 34]])
            ->assertOk()->assertJsonPath('criteria', [12, 34])->assertJsonPath('report_on', false);
        $this->assertSame([12, 34], $form->reportGuide()->first()->brain_items);
    }

    public function test_it_lists_responses_and_reads_one_in_full(): void
    {
        $form = $this->makeForm();
        $done = Entry::create(['form_id' => $form->id, 'token' => str_repeat('a', 40), 'status' => 'completed', 'email' => 'sam@example.com',
            'answers' => ['first_name' => 'Sam', 'email' => 'sam@example.com'], 'completed_at' => now()]);
        Entry::create(['form_id' => $form->id, 'token' => str_repeat('b', 40), 'status' => 'started', 'answers' => ['first_name' => 'Jo']]);
        $key = $this->key();

        $this->withToken($key)->getJson("/api/v1/brain/forms/{$form->slug}/entries")->assertOk()->assertJsonPath('total', 2);
        $this->withToken($key)->getJson("/api/v1/brain/forms/{$form->slug}/entries?status=done")->assertJsonPath('total', 1)->assertJsonPath('entries.0.name', 'Sam');
        $this->withToken($key)->getJson("/api/v1/brain/forms/{$form->slug}/entries?q=jo")->assertJsonPath('total', 1)->assertJsonPath('entries.0.name', 'Jo');

        $this->withToken($key)->getJson("/api/v1/brain/entries/{$done->id}")->assertOk()
            ->assertJsonPath('answers.first_name', 'Sam')->assertJsonPath('labels.first_name', 'First name')->assertJsonPath('name', 'Sam');
    }

    public function test_another_workspace_sees_nothing(): void
    {
        $form = $this->makeForm();
        $entry = Entry::create(['form_id' => $form->id, 'token' => str_repeat('c', 40)]);
        $other = Workspace::create(['name' => 'Someone else'])->newBrainKey();

        $this->withToken($other)->getJson("/api/v1/brain/forms/{$form->slug}")->assertNotFound();
        $this->withToken($other)->getJson("/api/v1/brain/entries/{$entry->id}")->assertNotFound();
        $this->withToken($other)->patchJson("/api/v1/brain/forms/{$form->slug}", ['name' => 'x'])->assertNotFound();
    }
}
