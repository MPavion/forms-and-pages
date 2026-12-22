<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Form;
use App\Models\Setting;
use App\Models\Site;
use App\Models\Workspace;
use App\Services\Forms\FormWebhook;
use App\Support\PublicUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Booking an appointment: recent bills first, then a free time from the booking calendar (Martin, 2026-12-21). */
class BookingFormTest extends TestCase
{
    use RefreshDatabase;

    private array $free = ['10:00', '10:30'];

    private array $customers = [];

    private int $bookingStatus = 201;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        PublicUrl::$resolver = fn () => ['93.184.216.34'];
        $this->travelTo('2027-01-04 09:00:00');
        foreach (['bookings_url' => 'https://bookings.example.com', 'bookings_token' => 'cal-token', 'bookings_service_id' => '6', 'bookings_provider_id' => '2'] as $k => $v) {
            Setting::put($k, $v);
        }
        Http::fake(function ($r) {
            $url = $r->url();

            return match (true) {
                str_contains($url, '/availabilities') => Http::response($r['date'] === '2027-01-05' ? $this->free : []),
                str_contains($url, '/customers') => $r->method() === 'POST' ? Http::response(['id' => 77], 201) : Http::response($this->customers),
                str_contains($url, '/appointments') => Http::response(['id' => 501, 'start' => $r['start'], 'end' => '2027-01-05 10:30:00'], $this->bookingStatus),
                default => Http::response([], 200),
            };
        });
    }

    protected function tearDown(): void
    {
        PublicUrl::$resolver = null;
        parent::tearDown();
    }

    private function entry(): Entry
    {
        Site::firstOrCreate(['workspace_id' => Workspace::main()->id, 'name' => 'Cut My Utility Bills'], ['domains' => 'cutmyutilitybills.com']);
        $this->artisan('forms:import-files', ['paths' => [database_path('imports/orders/cut-my-utility-bills-appointment.json')]])->assertSuccessful();
        $form = Form::firstWhere('slug', 'cut-my-utility-bills-appointment');
        $this->assertSame(30, $form->delete_files_after_days);
        $form->publish();
        $this->get('/f/'.$form->slug)->assertRedirect();

        return Entry::latest('id')->first();
    }

    private function answers(array $with = []): array
    {
        return $with + ['email' => 'Ann@Bakery.co.uk', 'first_name' => 'Ann', 'last_name' => 'Lee', 'business' => 'Bakery Ltd', 'mobile' => '07700 900123', 'appointment' => '2027-01-05 10:00'];
    }

    private function url(string $name, Entry $e): string
    {
        return route('forms.'.$name, [$e->form->slug, $e->token]);
    }

    private function uploadBill(Entry $e): void
    {
        $this->post($this->url('upload', $e), ['field' => 'bills', 'files' => [UploadedFile::fake()->create('bill.pdf', 50, 'application/pdf')]])->assertOk();
    }

    public function test_times_appear_only_after_the_bills(): void
    {
        $e = $this->entry();
        $this->getJson($this->url('times', $e))->assertOk()->assertJson(['days' => []])->assertJsonPath('needs', 'Please upload your documents first. Then you can choose a time.');
        Http::assertNothingSent();

        $this->uploadBill($e);
        $this->getJson($this->url('times', $e))->assertOk()->assertJsonMissingPath('needs')
            ->assertJsonPath('days', [['date' => '2027-01-05', 'label' => 'Tuesday 5 January', 'times' => ['10:00', '10:30']]]);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer cal-token') && $r['serviceId'] == 6 && $r['providerId'] == 2);
    }

    public function test_nothing_is_booked_without_bills(): void
    {
        $e = $this->entry();
        $this->postJson($this->url('complete', $e), ['answers' => $this->answers()])->assertStatus(422)->assertJsonStructure(['errors' => ['bills']]);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/appointments'));
        $this->assertFalse($e->fresh()->isDone());
    }

    public function test_a_booking_goes_into_the_calendar_once_and_is_passed_on(): void
    {
        $e = $this->entry();
        $this->uploadBill($e);
        $this->postJson($this->url('complete', $e), ['answers' => $this->answers()])->assertOk()->assertJson(['ok' => true]);
        $this->postJson($this->url('complete', $e), ['answers' => $this->answers()]);

        $this->assertCount(1, Http::recorded(fn ($r) => str_contains($r->url(), '/appointments')));
        Http::assertSent(fn ($r) => str_contains($r->url(), '/appointments') && $r['start'] === '2027-01-05 10:00:00' && $r['customerId'] === 77 && $r['providerId'] === 2);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), '/customers') && $r['email'] === 'ann@bakery.co.uk');
        $e->refresh();
        $this->assertSame('completed', $e->status);
        $this->assertSame(['id' => 501, 'starts_at' => '2027-01-05T10:00:00+00:00', 'ends_at' => '2027-01-05T10:30:00+00:00'], FormWebhook::payload($e, 'form.completed')['source']->appointment);
    }

    public function test_someone_who_booked_before_is_not_added_twice(): void
    {
        $this->customers = [['id' => 3, 'email' => 'xann@bakery.co.uk'], ['id' => 9, 'email' => 'ANN@bakery.co.uk']];
        $e = $this->entry();
        $this->uploadBill($e);
        $this->postJson($this->url('complete', $e), ['answers' => $this->answers()])->assertOk();
        Http::assertSent(fn ($r) => str_contains($r->url(), '/appointments') && $r['customerId'] === 9);
        Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), '/customers'));
    }

    public function test_a_time_that_has_gone_or_a_calendar_problem_keeps_the_form_open(): void
    {
        $e = $this->entry();
        $this->uploadBill($e);
        $this->postJson($this->url('complete', $e), ['answers' => $this->answers(['appointment' => '2027-01-05 14:00'])])
            ->assertStatus(422)->assertJsonPath('errors.appointment', 'Sorry, that time has just been taken. Please choose another.');
        $this->bookingStatus = 500;
        $this->postJson($this->url('complete', $e), ['answers' => $this->answers()])->assertStatus(422)->assertJsonStructure(['errors' => ['appointment']]);
        $this->assertFalse($e->fresh()->isDone());
        $this->assertArrayNotHasKey('appointment', $e->fresh()->meta ?? []);
    }

    public function test_other_forms_have_no_times(): void
    {
        $form = Form::create(['workspace_id' => Workspace::main()->id, 'name' => 'Plain', 'slug' => 'plain', 'headline' => 'Plain',
            'steps' => [['title' => 'One', 'fields' => [['key' => 'email', 'type' => 'email', 'label' => 'Email']]]]]);
        $form->publish();
        $this->get('/f/plain');
        $this->getJson($this->url('times', Entry::latest('id')->first()))->assertNotFound();
    }
}
