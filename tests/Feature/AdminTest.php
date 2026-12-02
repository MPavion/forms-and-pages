<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_load(): void
    {
        $form = $this->makeForm();
        $site = Site::create(['workspace_id' => $form->workspace_id, 'name' => 'Cut My Utility Bills', 'domains' => 'cutmyutilitybills.com']);
        $entry = Entry::create(['form_id' => $form->id, 'token' => str_repeat('d', 40), 'status' => 'completed', 'answers' => ['email' => 'a@b.co']]);
        $this->actingAs($this->admin());

        foreach (['/admin', '/admin/sites', '/admin/sites/create', "/admin/sites/{$site->id}/edit", '/admin/forms', '/admin/forms/create',
            "/admin/forms/{$form->id}/edit", '/admin/entries', "/admin/entries/{$entry->id}", '/admin/settings'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_people_who_are_not_admins_are_kept_out(): void
    {
        $this->get('/admin/forms')->assertRedirect('/admin/login');

        $user = User::create(['name' => 'Visitor', 'email' => 'v@example.test', 'password' => 'secret-password-1']);
        $this->actingAs($user)->get('/admin/forms')->assertForbidden();
    }

    public function test_publishing_keeps_old_versions(): void
    {
        $form = $this->makeForm();
        $first = $form->published_version_id;
        $form->update(['headline' => 'Changed']);
        $this->assertFalse($form->hasUnpublishedChanges(), 'Only questions are versioned.');

        $steps = $form->steps;
        $steps[0]['fields'][0]['label'] = 'Your first name';
        $form->update(['steps' => $steps]);
        $this->assertTrue($form->hasUnpublishedChanges());

        $form->publish();
        $this->assertNotSame($first, $form->fresh()->published_version_id);
        $this->assertSame(2, $form->versions()->count());
    }

    public function test_document_downloads_need_an_admin(): void
    {
        $form = $this->makeForm();
        $entry = Entry::create(['form_id' => $form->id, 'token' => str_repeat('e', 40)]);
        $this->get("/admin-files/entry/{$entry->id}/pack")->assertRedirect();

        $user = User::create(['name' => 'Visitor', 'email' => 'v@example.test', 'password' => 'secret-password-1']);
        $this->actingAs($user)->get("/admin-files/entry/{$entry->id}/pack")->assertForbidden();
    }
}
