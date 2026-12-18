<?php

namespace Tests\Feature;

use App\Jobs\SyncFormToBrain;
use App\Models\Entry;
use App\Models\Form;
use App\Models\Workspace;
use App\Services\Reports\BrainClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/** Each published form gets one item in Martin's brain describing it; answers never go there. */
class FormBrainItemTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{id: ?int, args: array}> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        BrainClient::$fakeSave = function (?int $id, array $args) {
            $this->saved[] = ['id' => $id, 'args' => $args];

            return $id ?? 501;
        };
    }

    protected function tearDown(): void
    {
        BrainClient::$fakeSave = null;
        parent::tearDown();
    }

    public function test_publishing_writes_the_form_into_the_brain_and_later_publishes_update_the_same_item(): void
    {
        $form = $this->makeForm(['made_by_ai' => 'gemini', 'category' => 'administrative']);
        Entry::create(['form_id' => $form->id, 'token' => str_repeat('a', 40), 'answers' => ['first_name' => 'Secret Sam']]);

        $this->assertSame(501, $form->brain_item_id);
        $args = $this->saved[0]['args'];
        $this->assertNull($this->saved[0]['id']);
        $this->assertSame('Form: Quote', $args['title']);
        $this->assertSame('webdesign', $args['area']);
        $this->assertStringContainsString('- First name [Short text, required]', $args['body_md']);
        $this->assertStringContainsString('- Agreement [Tick boxes, required]: I agree to be contacted about my quote.', $args['body_md']);
        $this->assertStringContainsString('First drafted by AI (gemini)', $args['body_md']);
        $this->assertStringContainsString('`'.$form->slug.'`', $args['body_md']);

        $form->update(['name' => 'Quote v2']);
        $form->publish();
        $this->assertSame(501, $this->saved[1]['id']);
        $this->assertStringContainsString('Live version: 2', $this->saved[1]['args']['body_md']);
        $this->assertStringNotContainsString('Secret Sam', implode(' ', array_map(fn ($s) => json_encode($s['args']), $this->saved)));
    }

    public function test_nothing_is_sent_when_the_brain_is_not_connected(): void
    {
        BrainClient::$fakeSave = null;
        Queue::fake();
        $this->makeForm();
        Queue::assertNotPushed(SyncFormToBrain::class);
    }

    public function test_a_failure_is_kept_on_the_form_and_retried(): void
    {
        BrainClient::$fakeSave = fn () => throw new RuntimeException('The brain did not answer (502).');
        $form = Form::create(['name' => 'X', 'headline' => 'X', 'steps' => [['fields' => [['key' => 'a', 'type' => 'text', 'label' => 'A']]]]]);
        try {
            $form->publish();
        } catch (RuntimeException) {
        }
        $this->assertSame('The brain did not answer (502).', $form->fresh()->brain_error);
    }

    public function test_linking_criteria_through_the_brain_refreshes_the_item(): void
    {
        $form = $this->makeForm();
        $key = Workspace::main()->newBrainKey();

        $this->withToken($key)->putJson("/api/v1/brain/forms/{$form->slug}/criteria", ['brain_items' => [77]])->assertOk();
        $this->assertStringContainsString('Marking criteria: #77. Reports are off.', end($this->saved)['args']['body_md']);
        $this->assertSame(501, end($this->saved)['id']);
    }
}
