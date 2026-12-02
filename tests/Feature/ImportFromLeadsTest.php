<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Form;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

class ImportFromLeadsTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/leads-import-'.uniqid();
        mkdir($this->dir.'/files/landing-uploads', 0777, true);
        file_put_contents($this->dir.'/files/landing-uploads/bill.pdf', '%PDF-1.4 test');

        $db = new PDO('sqlite:'.$this->dir.'/leads.sqlite');
        $db->exec('CREATE TABLE landing_pages (id INTEGER PRIMARY KEY, slug TEXT, headline TEXT, intro TEXT, thank_you TEXT, steps TEXT,
            logo_url TEXT, brand_colour TEXT, embed_sites TEXT, controller_name TEXT, controller_details TEXT, privacy_email TEXT,
            first_chase_after_hours INT, chase_after_days INT, max_chases INT, delete_files_after_days INT, active INT)');
        $db->exec('CREATE TABLE form_submissions (id INTEGER PRIMARY KEY, landing_page_id INT, lead_id INT, token TEXT, answers TEXT, meta TEXT,
            files TEXT, page_reached INT, status TEXT, opened_at TEXT, started_at TEXT, completed_at TEXT, chases_sent INT, last_chased_at TEXT,
            upload_link_sent_at TEXT, files_deleted_at TEXT, webhook_sent_at TEXT, created_at TEXT, updated_at TEXT)');
        $steps = json_encode([['title' => 'You', 'fields' => [['key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true],
            ['key' => 'bill', 'type' => 'file', 'label' => 'Bill']]]]);
        $db->prepare('INSERT INTO landing_pages VALUES (5, ?, ?, NULL, NULL, ?, NULL, ?, ?, ?, NULL, NULL, 1, 2, 2, 90, 1)')
            ->execute(['cut-my-utility-bills-quote', 'Compare your bills', $steps, '#00aa55', 'https://cutmyutilitybills.com', 'Cut My Utility Bills Ltd']);
        $db->prepare("INSERT INTO form_submissions VALUES (1, 5, 99, ?, ?, ?, ?, 1, 'completed', '2026-11-30 10:00:00', '2026-11-30 10:01:00',
            '2026-11-30 10:05:00', 0, NULL, NULL, NULL, NULL, '2026-11-30 10:00:00', '2026-11-30 10:05:00')")
            ->execute([str_repeat('c', 40), json_encode(['email' => 'Sam@Example.com']), json_encode(['utm_source' => 'google', 'campaign_id' => 3]),
                json_encode([['field' => 'bill', 'path' => 'landing-uploads/bill.pdf', 'name' => 'bill.pdf', 'size' => 13]])]);
    }

    public function test_copies_forms_entries_and_files_without_resending_webhooks(): void
    {
        Storage::fake('local');

        $this->artisan('forms:import-leads', ['--database' => $this->dir.'/leads.sqlite', '--files' => $this->dir.'/files',
            '--site' => 'Cut My Utility Bills', '--webhook' => 'https://leads.example.com/hook'])->assertSuccessful();

        $form = Form::where('slug', 'cut-my-utility-bills-quote')->sole();
        $this->assertTrue($form->isPublished());
        $this->assertSame('leads:5', $form->imported_from);
        $this->assertContains('https://cutmyutilitybills.com', $form->embedOrigins());

        $entry = Entry::sole();
        $this->assertSame(str_repeat('c', 40), $entry->token, 'Private links made by Leads keep working.');
        $this->assertSame('lead:99', $entry->external_ref);
        $this->assertSame('sam@example.com', $entry->email);
        $this->assertArrayNotHasKey('campaign_id', $entry->meta);
        $this->assertNotNull($entry->webhook_sent_at);
        Storage::disk('local')->assertExists($entry->files()->sole()->path);

        // Running it again adds nothing.
        $this->artisan('forms:import-leads', ['--database' => $this->dir.'/leads.sqlite'])->assertSuccessful();
        $this->assertSame(1, Entry::count());
    }

    public function test_needs_the_database_path(): void
    {
        $this->artisan('forms:import-leads')->assertFailed();
    }
}
