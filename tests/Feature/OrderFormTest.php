<?php

namespace Tests\Feature;

use App\Jobs\SendOrderToLeads;
use App\Models\Entry;
use App\Models\Form;
use App\Models\InviteCode;
use App\Models\Setting;
use App\Models\Workspace;
use App\Services\Forms\FormSchema;
use App\Services\Orders\LeadsClient;
use App\Support\PublicUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OrderFormTest extends TestCase
{
    use RefreshDatabase;

    private const MATCH = ['ref' => 'fsa:12345', 'name' => 'The Corner Cafe', 'address' => '1 High Street, Norwich', 'postcode' => 'NR1 1AA',
        'company_number' => null, 'records' => ['Food hygiene', 'Energy certificate'], 'reportable' => true, 'secret' => 'not for the page'];

    protected function setUp(): void
    {
        parent::setUp();
        PublicUrl::$resolver = fn () => ['93.184.216.34'];
        Setting::put('leads_url', 'https://leads.example.com');
        Setting::put('leads_report_key', 'leads-key');
    }

    protected function tearDown(): void
    {
        PublicUrl::$resolver = null;
        parent::tearDown();
    }

    private function orderForm(): Form
    {
        $def = json_decode(file_get_contents(base_path('database/imports/orders/cut-my-utility-bills-report.json')), true);
        $form = Form::create(['name' => $def['name'], 'headline' => $def['headline'], 'thank_you' => $def['thank_you'], 'steps' => $def['steps']]);
        $form->publish();

        return $form->fresh();
    }

    private function fakeOutside(array $match = self::MATCH, array $stripeSession = []): void
    {
        Http::fake([
            'api.postcodes.io/*' => Http::response(['result' => true]),
            'leads.example.com/api/v1/premises*' => Http::response(['postcode' => 'NR1 1AA', 'candidates' => [$match], 'unavailable' => []]), // Leads' real answer
            'leads.example.com/api/v1/reports' => Http::response(['id' => 77, 'status' => 'queued'], 201),
            'api.stripe.com/v1/checkout/sessions/*' => Http::response($stripeSession),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_a1B2c3D4e5', 'client_secret' => 'cs_test_a1B2c3D4e5_secret']),
        ]);
    }

    private function start(Form $form, string $query = ''): Entry
    {
        $this->get("/f/{$form->slug}".$query);

        return Entry::latest('id')->first();
    }

    private function answers(array $extra = []): array
    {
        return $extra + ['first_name' => 'Sam', 'last_name' => 'Lee', 'email' => 'sam@cornercafe.co.uk', 'mobile' => '07700 900123',
            'business' => 'Corner Cafe', 'postcode' => 'NR1 1AA', 'premises' => 'fsa:12345', 'decision_maker' => ['yes'], 'order' => []];
    }

    public function test_the_order_form_definition_is_accepted_and_shows_prices(): void
    {
        $form = $this->orderForm();
        $fields = collect($form->publishedVersion->steps)->flatMap(fn ($s) => $s['fields']);
        $order = $fields->firstWhere('type', 'order');
        $this->assertSame(2999, $order['base']['price_pence']);
        $this->assertSame(5, $fields->firstWhere('key', 'contracts')['max_files']);
        $this->assertSame('£29.99', FormSchema::money(2999));

        // A second order question, or a price out of range, is not accepted.
        $bad = $form->publishedVersion->steps;
        $bad[2]['fields'][] = ['key' => 'order2', 'type' => 'order', 'label' => 'Again', 'base' => ['label' => 'X', 'price_pence' => 100], 'options' => []];
        $this->assertCount(1, collect(FormSchema::clean($bad))->flatMap(fn ($s) => $s['fields'])->where('type', 'order'));
    }

    public function test_the_business_search_shows_only_what_the_page_needs(): void
    {
        $this->fakeOutside();
        $form = $this->orderForm();

        $res = $this->getJson(route('forms.premises', $form->slug).'?name=Corner%20Cafe&postcode=nr11aa')->assertOk();
        $this->assertSame('fsa:12345', $res->json('matches.0.ref'));
        $this->assertTrue($res->json('matches.0.reportable'));
        $this->assertArrayNotHasKey('secret', $res->json('matches.0'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'premises') && $r->hasHeader('Authorization', 'Bearer leads-key'));
    }

    public function test_a_valid_invitation_code_makes_the_whole_order_free_and_is_used_once(): void
    {
        Queue::fake();
        $this->fakeOutside();
        $form = $this->orderForm();
        InviteCode::make($form->workspace_id, 'Norwich cafes', 'CAFE-2027', 1);
        $entry = $this->start($form);

        $this->postJson(route('forms.code', [$form->slug, $entry->token]), ['code' => 'cafe2027'])->assertJson(['valid' => true]);
        $this->postJson(route('forms.code', [$form->slug, $entry->token]), ['code' => 'WRONG-CODE'])->assertJson(['valid' => false]);

        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => $this->answers([
            'order' => ['contract_check', 'specialist_help'], 'invite_code' => 'cafe-2027'])])->assertOk()->assertJson(['ok' => true]);

        $entry->refresh();
        $this->assertTrue($entry->isDone());
        $this->assertSame('free', $entry->meta['order']['status']);
        $this->assertSame(7997, $entry->meta['order']['full_pence']);
        $this->assertSame(0, $entry->meta['order']['total_pence']);
        $this->assertSame(1, InviteCode::sole()->uses);
        Queue::assertPushed(SendOrderToLeads::class);

        // Used up: a second person cannot use it.
        $other = $this->start($form);
        $this->postJson(route('forms.complete', [$form->slug, $other->token]), ['answers' => $this->answers(['invite_code' => 'CAFE-2027'])])
            ->assertStatus(422)->assertJsonPath('errors.invite_code', fn ($m) => str_contains($m, 'not valid'));
    }

    public function test_a_code_in_the_link_is_applied_without_showing_it(): void
    {
        $this->fakeOutside();
        $form = $this->orderForm();
        InviteCode::make($form->workspace_id, 'Norwich cafes', 'CAFE-2027', 1);
        $entry = $this->start($form, '?code=CAFE-2027');
        $this->get(route('forms.show', [$form->slug, $entry->token]))->assertOk()->assertDontSee('CAFE-2027')->assertSee('"invited":true', false);
    }

    public function test_an_invitation_from_the_link_is_used_when_they_finish(): void
    {
        Queue::fake();
        $this->fakeOutside();
        $form = $this->orderForm();
        InviteCode::make($form->workspace_id, 'Link invite', 'LINK-2027', 1);
        $entry = $this->start($form, '?code=LINK-2027');

        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => $this->answers()])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('free', $entry->fresh()->meta['order']['status']);
        $this->assertSame(1, InviteCode::sole()->uses);
    }

    public function test_a_paid_order_opens_stripe_and_finishes_only_when_stripe_confirms_the_full_amount(): void
    {
        Queue::fake();
        Setting::put('stripe_secret_key', 'sk_test_x');
        Setting::put('stripe_publishable_key', 'pk_test_x');
        $form = $this->orderForm();
        $entry = $this->start($form);

        $this->fakeOutside(self::MATCH, ['id' => 'cs_test_a1B2c3D4e5', 'client_reference_id' => (string) $entry->id, 'payment_status' => 'paid',
            'amount_total' => 4998, 'currency' => 'gbp', 'payment_intent' => 'pi_1']);

        $res = $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => $this->answers(['order' => ['contract_check']]), 'embed' => true]);
        $res->assertOk()->assertJsonPath('pay.client_secret', 'cs_test_a1B2c3D4e5_secret')->assertJsonPath('pay.key', 'pk_test_x');
        Http::assertSent(fn ($r) => $r->url() === 'https://api.stripe.com/v1/checkout/sessions' && $r['ui_mode'] === 'embedded'
            && (string) $r['client_reference_id'] === (string) $entry->id);

        $entry->refresh();
        $this->assertFalse($entry->isDone());
        $this->assertSame('awaiting_payment', $entry->meta['order']['status']);
        $this->assertSame(4998, $entry->meta['order']['total_pence']);

        $this->get(route('forms.paid', [$form->slug, $entry->token]).'?session_id=cs_test_a1B2c3D4e5&embed=1')->assertRedirect();
        $entry->refresh();
        $this->assertTrue($entry->isDone());
        $this->assertSame('paid', $entry->meta['order']['status']);
        $this->assertSame(4998, $entry->meta['order']['paid_pence']);
        Queue::assertPushed(SendOrderToLeads::class);
    }

    public function test_a_wrong_amount_from_stripe_does_not_finish_the_order(): void
    {
        Queue::fake();
        Setting::put('stripe_secret_key', 'sk_test_x');
        Setting::put('stripe_publishable_key', 'pk_test_x');
        $form = $this->orderForm();
        $entry = $this->start($form);
        $this->fakeOutside(self::MATCH, ['id' => 'cs_test_a1B2c3D4e5', 'client_reference_id' => (string) $entry->id, 'payment_status' => 'paid',
            'amount_total' => 100, 'currency' => 'gbp']);

        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => $this->answers()])->assertJsonPath('pay.client_secret', 'cs_test_a1B2c3D4e5_secret');
        $this->get(route('forms.paid', [$form->slug, $entry->token]).'?session_id=cs_test_a1B2c3D4e5');

        $this->assertFalse($entry->fresh()->isDone());
        Queue::assertNotPushed(SendOrderToLeads::class);
    }

    public function test_the_stripe_webhook_needs_a_valid_signature(): void
    {
        Queue::fake();
        Setting::put('stripe_secret_key', 'sk_test_x');
        Setting::put('stripe_publishable_key', 'pk_test_x');
        Setting::put('stripe_webhook_secret', 'whsec_test');
        $form = $this->orderForm();
        $entry = $this->start($form);
        $this->fakeOutside(self::MATCH, ['id' => 'cs_test_a1B2c3D4e5', 'client_reference_id' => (string) $entry->id, 'payment_status' => 'paid',
            'amount_total' => 2999, 'currency' => 'gbp']);
        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => $this->answers()]);

        $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_test_a1B2c3D4e5', 'client_reference_id' => (string) $entry->id]]]);
        $this->call('POST', route('stripe.webhook'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=forged', 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertStatus(400);
        $this->assertFalse($entry->fresh()->isDone());

        $t = time();
        $sig = hash_hmac('sha256', $t.'.'.$payload, 'whsec_test');
        $this->call('POST', route('stripe.webhook'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$sig}", 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertOk();
        $this->assertTrue($entry->fresh()->isDone());
    }

    public function test_no_public_records_means_no_payment_and_a_check_by_hand(): void
    {
        Queue::fake();
        $this->fakeOutside();
        $form = $this->orderForm();
        $entry = $this->start($form);

        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => $this->answers(['premises' => 'none'])])
            ->assertOk()->assertJson(['ok' => true]);

        $entry->refresh();
        $this->assertTrue($entry->isDone());
        $this->assertSame('manual', $entry->meta['order']['status']);
        $this->assertSame(0, $entry->meta['order']['paid_pence']);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'stripe.com'));
        Queue::assertPushed(SendOrderToLeads::class);
    }

    public function test_the_mobile_number_is_required(): void
    {
        $this->fakeOutside();
        $form = $this->orderForm();
        $entry = $this->start($form);
        $answers = $this->answers(['premises' => 'none']);
        unset($answers['mobile']);

        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => $answers])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['mobile']]);
    }

    public function test_the_finished_order_is_sent_to_martins_leads_once(): void
    {
        Queue::fake();
        $this->fakeOutside();
        $form = $this->orderForm();
        InviteCode::make($form->workspace_id, 'Test', 'FREE-1234', null);
        $entry = $this->start($form);
        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => $this->answers(['order' => ['specialist_help'], 'invite_code' => 'FREE-1234'])])
            ->assertOk();

        (new SendOrderToLeads($entry->id))->handle(app(LeadsClient::class));
        (new SendOrderToLeads($entry->id))->handle(app(LeadsClient::class));

        $sent = Http::recorded(fn ($r) => $r->url() === 'https://leads.example.com/api/v1/reports');
        $this->assertCount(1, $sent);
        $body = $sent->first()[0]->data();
        $this->assertSame('costs-check', $body['type']);
        $this->assertSame('sam@cornercafe.co.uk', $body['email']);
        $this->assertNotEmpty($body['phone']);
        $this->assertSame('free', $body['order']['way']);
        $this->assertSame(['report', 'specialist_help'], $body['order']['items']);
        $this->assertSame(77, $entry->fresh()->meta['leads_report_id']);
    }

    public function test_leads_can_ask_for_one_personal_code_per_business(): void
    {
        $form = $this->orderForm();
        $key = Workspace::main()->newApiKey();

        $res = $this->withToken($key)->postJson("/api/v1/forms/{$form->slug}/invite-codes", ['external_ref' => 'lead:42', 'label' => 'Leads: Corner Cafe', 'expires_in_days' => 60]);
        $res->assertCreated()->assertJsonPath('external_ref', 'lead:42')->assertJsonPath('usable', true)->assertJsonPath('max_uses', 1);
        $code = $res->json('code');
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code);
        $this->assertStringEndsWith("/f/{$form->slug}?code={$code}", $res->json('url'));

        // Asking again gives the same code, so a retried request never makes a second one.
        $this->withToken($key)->postJson("/api/v1/forms/{$form->slug}/invite-codes", ['external_ref' => 'lead:42'])->assertOk()->assertJsonPath('code', $code);
        $this->assertSame(1, InviteCode::count());
        $this->assertSame($form->id, InviteCode::first()->form_id);
        $this->assertNotNull(InviteCode::usable($form, $code));
        $this->assertTrue(InviteCode::first()->expires_at->between(now()->addDays(59), now()->addDays(61)));
    }

    public function test_a_code_lasts_three_working_days_unless_leads_says_otherwise(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 15:00', 'Europe/London'));
        $form = $this->orderForm();
        $key = Workspace::main()->newApiKey();

        $this->withToken($key)->postJson("/api/v1/forms/{$form->slug}/invite-codes", ['external_ref' => 'lead:1'])->assertCreated();
        $this->assertSame('2026-12-31', InviteCode::where('external_ref', 'lead:1')->first()->expires_at->setTimezone('Europe/London')->toDateString()); // Christmas skipped

        $this->withToken($key)->postJson("/api/v1/forms/{$form->slug}/invite-codes", ['external_ref' => 'lead:2', 'expires_at' => '2027-01-08T23:59:59+00:00'])->assertCreated();
        $this->assertSame('2027-01-08', InviteCode::where('external_ref', 'lead:2')->first()->expires_at->toDateString());

        // Asked again after it ran out and was never used: the same code, with a new end date.
        Carbon::setTestNow(Carbon::parse('2027-01-11 10:00', 'Europe/London'));
        $res = $this->withToken($key)->postJson("/api/v1/forms/{$form->slug}/invite-codes", ['external_ref' => 'lead:2', 'expires_at' => '2027-01-14T23:59:59+00:00'])->assertOk();
        $this->assertTrue($res->json('usable'));
        $this->assertSame('2027-01-14', InviteCode::where('external_ref', 'lead:2')->first()->expires_at->toDateString());
        $this->assertSame(2, InviteCode::count());
    }

    public function test_codes_need_a_key_and_an_order_form(): void
    {
        $form = $this->orderForm();
        $this->postJson("/api/v1/forms/{$form->slug}/invite-codes", ['external_ref' => 'lead:1'])->assertUnauthorized();

        $plain = Form::create(['name' => 'Plain', 'headline' => 'Plain', 'steps' => [['title' => 'One', 'fields' => [['key' => 'email', 'label' => 'Email', 'type' => 'email']]]]]);
        $plain->publish();
        $key = Workspace::main()->newApiKey();
        $this->withToken($key)->postJson("/api/v1/forms/{$plain->slug}/invite-codes", ['external_ref' => 'lead:1'])->assertStatus(422);
        $this->assertSame(0, InviteCode::count());
    }

    public function test_the_order_tells_leads_which_business_its_code_was_for(): void
    {
        $form = $this->orderForm();
        $code = InviteCode::make($form->workspace_id, 'Leads: Corner Cafe', null, 1, $form->id);
        $code->update(['external_ref' => 'lead:42']);
        $payload = SendOrderToLeads::payload(Entry::create(['form_id' => $form->id, 'token' => str_repeat('c', 40), 'email' => 'sam@cornercafe.co.uk']),
            ['items' => [['value' => 'report']], 'paid_pence' => 0, 'way' => 'free', 'code_label' => $code->label, 'code_ref' => $code->external_ref, 'business' => []]);
        $this->assertSame('lead:42', $payload['order']['invite_ref']);
        $this->assertSame('Leads: Corner Cafe', $payload['order']['code']);
    }

    /** @return array<string, mixed> the order part of what the page is given */
    private function pageOrder(Entry $entry): array
    {
        $html = $this->get($entry->url())->assertOk()->getContent();

        return ['ended' => str_contains($html, '"ended":true'), 'personal' => str_contains($html, '"personal":true'), 'invited' => str_contains($html, '"invited":true')];
    }

    public function test_a_personal_invitation_is_told_about_the_emails_and_a_general_code_is_not(): void
    {
        $form = $this->orderForm();
        $code = InviteCode::make($form->workspace_id, 'Leads: Corner Cafe', 'LEAD-1234-ABCD', 1, $form->id, now()->addDays(3));
        $code->update(['external_ref' => 'lead:42']);
        InviteCode::make($form->workspace_id, 'LinkedIn', 'POST-1234', 5);

        $this->assertSame(['ended' => false, 'personal' => true, 'invited' => true], $this->pageOrder($this->start($form, '?code=LEAD-1234-ABCD')));
        $this->assertSame(['ended' => false, 'personal' => false, 'invited' => true], $this->pageOrder($entry = $this->start($form, '?code=POST-1234')));
        $this->postJson(route('forms.code', [$form->slug, $entry->token]), ['code' => 'LEAD-1234-ABCD'])->assertJson(['valid' => true, 'personal' => true]);
        $this->postJson(route('forms.code', [$form->slug, $entry->token]), ['code' => 'POST-1234'])->assertJson(['valid' => true, 'personal' => false]);
    }

    public function test_an_invitation_that_ran_out_says_so_and_never_claims_to_be_applied(): void
    {
        $this->fakeOutside();
        $form = $this->orderForm();
        InviteCode::make($form->workspace_id, 'Leads: Corner Cafe', 'LEAD-1234-ABCD', 1, $form->id, now()->addDays(3));
        $open = $this->start($form, '?code=LEAD-1234-ABCD');
        $this->assertTrue($this->pageOrder($open)['invited']);

        $this->travel(4)->days();
        // Still open in their browser: refused with a clear reason, not charged.
        $this->postJson(route('forms.complete', [$form->slug, $open->token]), ['answers' => $this->answers()])
            ->assertStatus(422)->assertJsonPath('errors.order', fn ($m) => str_contains($m, 'invitation has just ended'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'stripe.com'));

        $this->assertSame(['ended' => true, 'personal' => false, 'invited' => false], $this->pageOrder($open));
        $this->assertSame(['ended' => true, 'personal' => false, 'invited' => false], $this->pageOrder($this->start($form, '?code=LEAD-1234-ABCD')));
    }
}
