<?php

namespace Tests\Feature;

use App\Jobs\WriteEntryReport;
use App\Models\AiUsage;
use App\Models\Entry;
use App\Models\EntryReport;
use App\Models\Form;
use App\Models\ReportGuide;
use App\Models\Setting;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiReply;
use App\Services\Forms\FormDesk;
use App\Services\Forms\FormMailer;
use App\Services\Forms\FormSchema;
use App\Services\Forms\FormScoring;
use App\Services\Reports\BrainClient;
use App\Services\Reports\ReportDesk;
use App\Support\PublicUrl;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class AiReportsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{to: string, subject: string, body: string}> */
    private array $sent = [];

    /** @var list<array{provider: string, model: string, system: string, prompt: string}> */
    private array $calls = [];

    /** Providers that fail when asked. */
    private array $failing = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:00', 'Europe/London'));
        $sent = &$this->sent;
        $this->app->instance(FormMailer::class, new class($sent) extends FormMailer
        {
            public function __construct(private array &$log) {}

            public function send(Entry $entry, string $to, string $subject, string $body, bool $withUnsubscribe = false): bool
            {
                $this->log[] = compact('to', 'subject', 'body');

                return true;
            }
        });
        AiClient::$fake = function (string $provider, string $model, string $system, string $prompt, array $schema) {
            $this->calls[] = compact('provider', 'model', 'system', 'prompt');
            if (in_array($provider, $this->failing, true)) {
                throw new RuntimeException('Service unavailable');
            }

            return new AiReply(['title' => 'Your energy style, Sam', 'summary' => 'You recharge best on your own.',
                'sections' => [['heading' => 'What your answers say', 'body' => "You prefer quiet evenings.\n\nYou plan ahead."], ['heading' => '', 'body' => 'dropped']]],
                $provider, $model, 2000, 1500);
        };
        BrainClient::$fake = fn (int $id) => ['title' => 'Personality marking criteria', 'text' => "#{$id} Personality marking criteria\nIntroversion: quiet, reflective."];
    }

    protected function tearDown(): void
    {
        AiClient::$fake = null;
        BrainClient::$fake = null;
        PublicUrl::$resolver = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function form(array $guide = []): Form
    {
        $choice = fn (string $key, string $label) => ['key' => $key, 'type' => 'radio', 'label' => $label, 'required' => true,
            'options' => [['value' => 'a', 'label' => 'Agree', 'score' => 2], ['value' => 'b', 'label' => 'Disagree', 'score' => 0]]];
        $form = Form::create(['name' => 'Personality', 'headline' => 'Your personality type', 'steps' => FormSchema::clean([
            ['title' => 'You', 'fields' => [$choice('quiet', 'I like quiet evenings'), $choice('plan', 'I plan ahead'), $choice('people', 'Crowds tire me')]],
            ['title' => 'Contact', 'fields' => [
                ['key' => 'first_name', 'type' => 'text', 'label' => 'First name', 'prefill' => 'first_name'],
                ['key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                ['key' => 'tel', 'type' => 'phone', 'label' => 'Phone'],
            ]],
        ]), 'scoring' => FormScoring::clean(['results' => [['min' => 0, 'max' => 6, 'title' => 'The quiet planner', 'text' => 'You scored {score} of {max}.']], 'show_score' => true])]);
        $form->publish();
        ReportGuide::create($guide + ['form_id' => $form->id, 'active' => true, 'guide' => 'Explain their type in three sections.', 'brain_items' => ['#2801'],
            'provider' => 'gemini', 'hold_for_review' => true]);

        return $form->fresh();
    }

    private function finish(Form $form, array $answers = []): Entry
    {
        $entry = app(FormDesk::class)->start($form);
        $errors = app(FormDesk::class)->complete($entry, $answers + ['quiet' => 'a', 'plan' => 'a', 'people' => 'b', 'first_name' => 'Sam',
            'email' => 'sam@example.test', 'tel' => '07700 900123']);
        $this->assertSame([], $errors);

        return $entry->fresh();
    }

    public function test_finishing_a_form_writes_a_report_that_waits_for_approval_then_shows_on_their_page_and_emails_the_link(): void
    {
        $entry = $this->finish($this->form());
        $report = EntryReport::sole();
        Queue::assertPushed(WriteEntryReport::class, fn ($job) => $job->reportId === $report->id);

        app(ReportDesk::class)->write($report);
        $report->refresh();
        $this->assertSame('held', $report->status);
        $this->assertSame('Your energy style, Sam', $report->title);
        $this->assertCount(1, $report->sections, 'A section with no heading is dropped.');
        $this->assertSame([['id' => 2801, 'title' => 'Personality marking criteria']], $report->inputs['brain']);
        $this->assertGreaterThan(0, $report->cost_micro_usd);
        $this->assertSame(1, AiUsage::sole()->calls);

        $this->get($entry->url())->assertOk()->assertSee('We are preparing your personal report')->assertDontSee('Your energy style, Sam');
        $this->assertCount(1, $this->sent, 'Only the results email so far.');

        app(ReportDesk::class)->approve($report);
        $this->get($entry->url())->assertOk()->assertSee('Your energy style, Sam')->assertSee('You plan ahead.')->assertSee(ReportGuide::DEFAULT_DISCLAIMER)
            ->assertSee('The quiet planner');
        $this->assertSame('sam@example.test', $this->sent[1]['to']);
        $this->assertStringContainsString('Your report is ready', $this->sent[1]['subject']);
        $this->assertStringContainsString($entry->url(), $this->sent[1]['body']);
        $this->assertNotNull($report->fresh()->emailed_at);
    }

    public function test_the_ai_gets_the_guide_criteria_answers_and_results_but_never_contact_details(): void
    {
        $this->finish($this->form());
        app(ReportDesk::class)->write(EntryReport::sole());
        $prompt = $this->calls[0]['prompt'];

        $this->assertSame('gemini', $this->calls[0]['provider']);
        $this->assertSame('gemini-3.5-flash-lite', $this->calls[0]['model']);
        $this->assertStringContainsString('Explain their type in three sections.', $prompt);
        $this->assertStringContainsString('Introversion: quiet, reflective.', $prompt);
        $this->assertStringContainsString('- I like quiet evenings: Agree', $prompt);
        $this->assertStringContainsString('You scored 4 of 6.', $prompt);
        $this->assertStringContainsString('First name: Sam', $prompt);
        $this->assertStringNotContainsString('sam@example.test', $prompt);
        $this->assertStringNotContainsString('07700', $prompt);
        $this->assertStringContainsString('Never diagnose', $this->calls[0]['system']);
    }

    public function test_no_thin_reports_and_no_report_without_a_switched_on_guide(): void
    {
        $form = $this->form(['min_answers' => 5]);
        $this->finish($form);
        $report = app(ReportDesk::class)->write(EntryReport::sole());
        $this->assertSame('skipped', $report->status);
        $this->assertSame([], $this->calls);

        $form->reportGuide->update(['active' => false]);
        $this->finish($form);
        $this->assertSame(1, EntryReport::count());
    }

    public function test_nothing_is_written_once_the_monthly_limit_is_reached_and_it_catches_up_later(): void
    {
        Setting::put('ai_monthly_cap_gbp', '1');
        AiUsage::create(['day' => now('Europe/London')->toDateString(), 'provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'cost_micro_usd' => 2_000_000]);
        $this->finish($this->form());

        $report = app(ReportDesk::class)->write(EntryReport::sole());
        $this->assertSame('over_cap', $report->status);
        $this->assertSame([], $this->calls);

        Setting::put('ai_monthly_cap_gbp', '10');
        Carbon::setTestNow(now()->addMinutes(20));
        $this->assertSame(['emailed' => 0, 'written' => 1], app(ReportDesk::class)->catchUp());
        $this->assertSame('held', $report->fresh()->status);
    }

    public function test_the_backup_ai_writes_it_when_the_first_one_fails_and_failures_are_kept(): void
    {
        $this->failing = ['gemini'];
        $this->finish($this->form(['backup_provider' => 'anthropic']));
        $report = app(ReportDesk::class)->write(EntryReport::sole());
        $this->assertSame('held', $report->status);
        $this->assertSame('anthropic', $report->provider);
        $this->assertSame('claude-opus-5-5', $report->model);

        $this->failing = ['gemini', 'anthropic'];
        $report = app(ReportDesk::class)->write($report, again: true);
        $this->assertSame('failed', $report->status);
        $this->assertStringContainsString('Service unavailable', $report->error);
    }

    public function test_without_review_it_shows_at_once_and_the_email_waits_for_8am(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 21:30', 'Europe/London'));
        $entry = $this->finish($this->form(['hold_for_review' => false]));
        app(ReportDesk::class)->write(EntryReport::sole());
        $this->get($entry->url())->assertSee('Your energy style, Sam');
        $this->assertCount(1, $this->sent, 'No report email at night.');

        Carbon::setTestNow(Carbon::parse('2026-12-19 08:05', 'Europe/London'));
        $this->assertSame(1, app(ReportDesk::class)->catchUp()['emailed']);
        $this->assertCount(2, $this->sent);
        $this->assertSame(0, app(ReportDesk::class)->catchUp()['emailed'], 'Never twice.');
    }

    public function test_unsubscribed_people_and_emails_they_did_not_type_are_never_emailed(): void
    {
        $form = $this->form(['hold_for_review' => false]);
        $entry = $this->finish($form);
        $entry->update(['unsubscribed_at' => now()]);
        app(ReportDesk::class)->write(EntryReport::sole());
        $this->assertCount(1, $this->sent);

        $other = app(FormDesk::class)->linkFor($form, 'lead:9', ['email' => 'known@example.test']);
        $other->update(['status' => 'completed', 'completed_at' => now(), 'answers' => ['quiet' => 'a', 'plan' => 'a', 'people' => 'a']]);
        $report = app(ReportDesk::class)->queue($other);
        app(ReportDesk::class)->write($report);
        $this->assertSame('ready', $report->fresh()->status);
        $this->assertCount(1, $this->sent, 'Not to an address only another system gave us.');
    }

    public function test_the_brain_is_read_through_its_mcp_endpoint(): void
    {
        BrainClient::$fake = null;
        PublicUrl::$resolver = fn () => ['104.21.1.1'];
        Setting::put('brain_token', 'brain-secret');
        Http::fake(['brain.pavion.net/*' => Http::sequence()
            ->push(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['protocolVersion' => '2025-06-18']], 200, ['Mcp-Session-Id' => 'abc'])
            ->push('', 202)
            ->push("event: message\ndata: ".json_encode(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['content' => [['type' => 'text', 'text' => "#2801 Personality criteria\nspace: business\n\nIntroverts recharge alone."]]]])."\n\n",
                200, ['Content-Type' => 'text/event-stream'])]);

        $item = app(BrainClient::class)->item(2801);
        $this->assertSame('Personality criteria', $item['title']);
        $this->assertStringContainsString('Introverts recharge alone.', $item['text']);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer brain-secret') && ($r['method'] ?? null) === 'tools/call'
            && $r['params']['name'] === 'get-item' && $r->hasHeader('Mcp-Session-Id', 'abc'));
    }

    public function test_gemini_and_chatgpt_replies_are_read_and_costed(): void
    {
        AiClient::$fake = null;
        Setting::put('gemini_api_key', 'g-key');
        Setting::put('openai_api_key', 'o-key');
        $report = json_encode(['title' => 'T', 'summary' => 'S', 'sections' => [['heading' => 'H', 'body' => 'B']]]);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'thinking', 'thought' => true], ['text' => $report]]], 'finishReason' => 'STOP']],
                'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 400, 'thoughtsTokenCount' => 100]]),
            'api.openai.com/*' => Http::response(['model' => 'gpt-6.1-terra', 'choices' => [['message' => ['content' => $report], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 500]]),
        ]);
        $ai = app(AiClient::class);

        $g = $ai->json('gemini', 'gemini-3.5-flash-lite', 'sys', 'prompt', ReportDesk::SCHEMA);
        $this->assertSame('T', $g->data['title']);
        $this->assertSame(500, $g->outputTokens);
        $this->assertSame(1000 * 0.30 + 500 * 2.50, (float) $g->costMicroUsd);

        $o = $ai->json('openai', 'gpt-6.1-terra', 'sys', 'prompt', ReportDesk::SCHEMA);
        $this->assertSame('B', $o->data['sections'][0]['body']);
        $this->assertSame(1000 + 2500, $o->costMicroUsd);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'openai') && $r->hasHeader('Authorization', 'Bearer o-key') && $r['response_format']['json_schema']['strict'] === true);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'gemini-3.5-flash-lite:generateContent') && $r->hasHeader('x-goog-api-key', 'g-key'));
        $this->assertSame(2, AiUsage::count());
    }

    public function test_claude_is_asked_through_anthropics_library_with_a_fallback_and_a_json_schema(): void
    {
        AiClient::$fake = null;
        Setting::put('anthropic_api_key', 'a-key');
        $history = [];
        $stack = HandlerStack::create(new MockHandler([new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'content' => [['type' => 'text', 'text' => json_encode(['title' => 'T', 'summary' => 'S', 'sections' => [['heading' => 'H', 'body' => 'B']]])]],
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 500, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
        ]))]));
        $stack->push(Middleware::history($history));
        AiClient::$anthropicTransport = new GuzzleClient(['handler' => $stack]);

        try {
            $reply = app(AiClient::class)->json('anthropic', 'claude-opus-5-5', 'house rules', 'the prompt', ReportDesk::SCHEMA);
        } finally {
            AiClient::$anthropicTransport = null;
        }

        $this->assertSame('T', $reply->data['title']);
        $this->assertSame(1000 * 4 + 500 * 20, $reply->costMicroUsd);
        $request = $history[0]['request'];
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('Bearer a-key', $request->getHeaderLine('Authorization'));
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $this->assertSame('default', $body['fallbacks']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertSame('house rules', $body['system']);
    }

    public function test_the_admin_pages_for_guides_and_reports_load(): void
    {
        $entry = $this->finish($this->form());
        $report = app(ReportDesk::class)->write(EntryReport::sole());
        $guide = ReportGuide::sole();
        $this->actingAs($this->admin());

        $this->get('/admin/report-guides')->assertOk()->assertSee('Personality');
        $this->get('/admin/report-guides/create')->assertOk();
        $this->get("/admin/report-guides/{$guide->id}/edit")->assertOk()->assertSee('Explain their type in three sections.');
        $this->get('/admin/entry-reports')->assertOk()->assertSee('Your energy style, Sam');
        $this->get("/admin/entry-reports/{$report->id}")->assertOk()->assertSee('You plan ahead.')->assertSee('Personality marking criteria');
        $this->get('/admin/settings')->assertOk()->assertSee('Monthly limit');
        $this->assertNotNull($entry);
    }
}
