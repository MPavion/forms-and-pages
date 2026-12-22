<?php

namespace Tests\Feature;

use App\Filament\Resources\Sites\Pages\EditSite;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\Site;
use App\Models\Workspace;
use App\Services\Reports\NotifuseClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Each brand's newsletter sign-ups go to its own Notifuse workspace. */
class NotifusePerSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        NotifuseClient::$fake = null;
        parent::tearDown();
    }

    private function site(string $name, array $more = []): Site
    {
        return Site::create($more + ['workspace_id' => Workspace::main()->id, 'name' => $name, 'domains' => $name]);
    }

    public function test_sign_ups_go_to_the_workspace_of_the_website_the_person_used(): void
    {
        Setting::put('notifuse_workspace_id', 'ws_default');
        Setting::put('notifuse_api_key', 'key_default');
        $main = $this->site('martinpavion.com');
        $spirit = $this->site('spiritualjourneywork.com', ['notifuse_workspace_id' => 'ws_spirit', 'notifuse_api_key' => 'key_spirit']);
        $keyless = $this->site('example.com', ['notifuse_workspace_id' => 'ws_example']);
        $form = $this->makeForm(['site_id' => $main->id]);
        $guide = $form->reportGuide()->create(['workspace_id' => $form->workspace_id, 'newsletter_field' => 'consent', 'notifuse_list' => 'quiz']);
        $calls = [];
        NotifuseClient::$fake = function ($method, $path, $data, $key) use (&$calls) {
            $calls[] = [$data['workspace_id'], $key];

            return [];
        };
        $sent = function (?Site $site) use ($form, $guide, &$calls) {
            $calls = [];
            $entry = Entry::create(['form_id' => $form->id, 'form_version_id' => $form->published_version_id, 'site_id' => $site?->id, 'status' => 'completed',
                'completed_at' => now(), 'email' => 'ann@example.test', 'answers' => ['email' => 'ann@example.test', 'consent' => ['yes']]]);
            app(NotifuseClient::class)->sync($entry, $guide);

            return collect($calls)->unique()->values()->all();
        };

        $this->assertSame([['ws_spirit', 'key_spirit']], $sent($spirit));
        $this->assertSame([['ws_default', 'key_default']], $sent($main));
        $this->assertSame([['ws_example', 'key_default']], $sent($keyless));
        $main->update(['notifuse_workspace_id' => 'ws_martin', 'notifuse_api_key' => 'key_martin']);
        $form->refresh();
        $this->assertSame([['ws_martin', 'key_martin']], $sent(null), 'No website noted: the form\'s main website.');
    }

    public function test_the_key_is_stored_encrypted_never_shown_and_kept_when_left_blank(): void
    {
        $site = $this->site('martinpavion.com', ['notifuse_workspace_id' => 'ws_a', 'notifuse_api_key' => 'secret-key-1']);
        $this->assertStringNotContainsString('secret-key-1', (string) DB::table('sites')->value('notifuse_api_key'));
        $this->actingAs($this->admin());
        $this->get("/admin/sites/{$site->id}/edit")->assertOk()->assertSee('A key is saved')->assertDontSee('secret-key-1');
        Livewire::test(EditSite::class, ['record' => $site->id])->fillForm(['notifuse_workspace_id' => 'ws_b'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['ws_b', 'secret-key-1'], [$site->fresh()->notifuse_workspace_id, $site->fresh()->notifuse_api_key]);
        Livewire::test(EditSite::class, ['record' => $site->id])->fillForm(['notifuse_api_key' => 'secret-key-2'])->call('save');
        $this->assertSame('secret-key-2', $site->fresh()->notifuse_api_key);
    }
}
