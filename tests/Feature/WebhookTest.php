<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Services\Forms\FormDesk;
use App\Services\Forms\FormWebhook;
use App\Support\PublicUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PublicUrl::$resolver = null;
        parent::tearDown();
    }

    public function test_finished_entries_are_sent_signed(): void
    {
        PublicUrl::$resolver = fn () => ['93.184.215.14'];
        Http::fake(['*' => Http::response('ok')]);
        $form = $this->makeForm(['webhook_url' => 'https://leads.example.com/forms/webhook']);
        $entry = app(FormDesk::class)->linkFor($form, 'lead:42', ['first_name' => 'Sam']);
        app(FormDesk::class)->complete($entry, ['first_name' => 'Sam', 'email' => 'sam@example.com', 'consent' => ['yes']]);

        Http::assertSent(function (Request $r) use ($form) {
            $body = json_decode($r->body(), true);

            return $r->url() === 'https://leads.example.com/forms/webhook'
                && $r->header('X-Forms-Signature')[0] === FormWebhook::signature($r->body(), $form->signingSecret())
                && $body['submission']['external_ref'] === 'lead:42'
                && $body['answers']['email'] === 'sam@example.com'
                && $body['consent']['text'] === 'I agree to be contacted about my quote.';
        });
        $this->assertNotNull(Entry::sole()->webhook_sent_at);
    }

    public function test_private_network_addresses_are_refused(): void
    {
        $form = $this->makeForm(['webhook_url' => 'http://127.0.0.1/hook']);
        $entry = app(FormDesk::class)->start($form);

        $this->expectException(RuntimeException::class);
        app(FormWebhook::class)->send($entry->load('form'), 'form.completed');
    }
}
