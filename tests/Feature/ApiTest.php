<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_leads_can_make_a_prefilled_private_link_once_per_person(): void
    {
        $form = $this->makeForm();
        $key = Workspace::main()->newApiKey();

        $res = $this->withToken($key)->postJson("/api/v1/forms/{$form->slug}/links", ['external_ref' => 'lead:7', 'prefill' => ['first_name' => 'Sam', 'email' => 'sam@example.com']]);
        $res->assertCreated()->assertJsonPath('external_ref', 'lead:7')->assertJsonPath('status', 'sent');
        $this->assertStringContainsString("/f/{$form->slug}/", $res->json('url'));

        $this->withToken($key)->postJson("/api/v1/forms/{$form->slug}/links", ['external_ref' => 'lead:7'])->assertOk()->assertJsonPath('id', $res->json('id'));
        $this->assertSame(1, Entry::count());

        $this->withToken($key)->getJson('/api/v1/entries/'.$res->json('id'))->assertOk()->assertJsonPath('external_ref', 'lead:7')
            ->assertJsonPath('form.slug', $form->slug)->assertJsonPath('submission.link', $res->json('url'))->assertJsonPath('files', []);
    }

    public function test_a_valid_key_is_needed(): void
    {
        $form = $this->makeForm();
        $this->postJson("/api/v1/forms/{$form->slug}/links", ['external_ref' => 'x'])->assertUnauthorized();
        $this->withToken('fap_wrong')->postJson("/api/v1/forms/{$form->slug}/links", ['external_ref' => 'x'])->assertUnauthorized();
    }

    public function test_another_workspace_cannot_see_entries(): void
    {
        $form = $this->makeForm();
        $entry = Entry::create(['form_id' => $form->id, 'token' => str_repeat('b', 40)]);
        $other = Workspace::create(['name' => 'Someone else'])->newApiKey();

        $this->withToken($other)->getJson("/api/v1/entries/{$entry->id}")->assertNotFound();
        $this->withToken($other)->postJson("/api/v1/forms/{$form->slug}/links", ['external_ref' => 'x'])->assertNotFound();
    }
}
