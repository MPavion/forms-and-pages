<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Services\Forms\AddressLookup;
use App\Services\Forms\FormSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Hidden and live values, the Country list and the Address lookup (Martin, 2026-12-18). */
class HiddenCountryAddressTest extends TestCase
{
    use RefreshDatabase;

    private function form()
    {
        $form = $this->makeForm(['steps' => [['title' => 'About you', 'fields' => [
            ['key' => 'service_id', 'type' => 'hidden', 'label' => 'Service', 'value_from' => 'url'],
            ['key' => 'started', 'type' => 'hidden', 'label' => 'Started', 'value_from' => 'date'],
            ['key' => 'page', 'type' => 'hidden', 'label' => 'Page', 'value_from' => 'page_url'],
            ['key' => 'source', 'type' => 'hidden', 'label' => 'Source', 'value_from' => 'utm_source'],
            ['key' => 'name', 'type' => 'text', 'label' => 'Name', 'required' => true],
            ['key' => 'hypnosis_goal', 'type' => 'text', 'label' => 'Your goal', 'required' => true, 'visible_if' => ['field' => 'service_id', 'equals' => '11']],
            ['key' => 'country', 'type' => 'country', 'label' => 'Country', 'required' => true],
            ['key' => 'home', 'type' => 'address', 'label' => 'Address'],
        ]]]]);
        $form->publish();

        return $form;
    }

    public function test_hidden_fields_are_filled_from_the_link_and_never_shown(): void
    {
        $form = $this->form();
        $this->get('/f/'.$form->slug.'?service_id=11&utm_source=facebook')->assertRedirect();
        $entry = Entry::latest('id')->first();

        $this->assertSame('11', $entry->prefill['service_id']);
        $this->assertSame('facebook', $entry->prefill['source']);
        $this->assertSame(now('Europe/London')->format('Y-m-d'), $entry->prefill['started']);
        $this->assertStringContainsString('service_id=11', $entry->prefill['page']);

        $names = collect(FormSchema::toSurvey($form->steps)['pages'][0]['elements'])->pluck('name');
        $this->assertNotContains('service_id', $names);
        $this->assertContains('hypnosis_goal', $names, 'Rules can use hidden values.');
    }

    public function test_an_embedded_form_reads_the_host_pages_link(): void
    {
        $form = $this->form();
        $this->get('/f/'.$form->slug.'?embed=1&src=https://martinpavion.com/book&hq='.urlencode('?service_id=5'));
        $entry = Entry::latest('id')->first();
        $this->assertSame('5', $entry->prefill['service_id']);
        $this->assertSame('https://martinpavion.com/book', $entry->prefill['page']);
    }

    public function test_hidden_values_cannot_be_changed_by_the_browser_and_drive_rules(): void
    {
        $form = $this->form();
        $this->get('/f/'.$form->slug.'?service_id=11');
        $entry = Entry::latest('id')->first();

        $r = $this->postJson(route('forms.complete', [$form->slug, $entry->token]),
            ['answers' => ['name' => 'Ann', 'country' => 'United Kingdom', 'service_id' => '99']]);
        $r->assertStatus(422)->assertJsonPath('errors.hypnosis_goal', 'Please fill this in.');

        $this->postJson(route('forms.complete', [$form->slug, $entry->token]),
            ['answers' => ['name' => 'Ann', 'country' => 'United Kingdom', 'hypnosis_goal' => 'Sleep', 'service_id' => '99']])->assertOk();
        $this->assertSame('11', $entry->fresh()->answers['service_id']);
    }

    public function test_country_must_come_from_the_list(): void
    {
        $form = $this->form();
        $this->get('/f/'.$form->slug);
        $entry = Entry::latest('id')->first();
        $this->postJson(route('forms.complete', [$form->slug, $entry->token]), ['answers' => ['name' => 'Ann', 'country' => 'Atlantis']])
            ->assertStatus(422)->assertJsonPath('errors.country', 'Please choose a country from the list.');

        $country = collect(FormSchema::toSurvey($form->steps)['pages'][0]['elements'])->firstWhere('name', 'country');
        $this->assertSame('United Kingdom', $country['choices'][0]);
        $this->assertGreaterThan(240, count($country['choices']));
    }

    public function test_address_suggestions_from_a_postcode_or_photon(): void
    {
        Http::fake([
            'api.postcodes.io/*' => Http::response(['result' => ['admin_ward' => 'Dukes', 'admin_district' => 'Sefton', 'country' => 'England']]),
            'photon.komoot.io/*' => Http::response(['features' => [['properties' => ['housenumber' => '10', 'street' => 'Lord Street', 'city' => 'Southport', 'postcode' => 'PR8 1QD', 'country' => 'United Kingdom']]]]),
        ]);
        $this->assertSame("Dukes\nSefton\nPR8 1QD\nEngland", AddressLookup::search('pr81qd')[0]['address']);
        $this->assertSame('10 Lord Street, Southport, PR8 1QD, United Kingdom', AddressLookup::search('10 Lord Street')[0]['label']);

        $form = $this->form();
        $this->getJson('/f/'.$form->slug.'/address?q=10%20Lord%20Street')->assertOk()->assertJsonPath('results.0.postcode', 'PR8 1QD');
    }

    public function test_the_builder_offers_the_new_fields(): void
    {
        $form = $this->form();
        $this->actingAs($this->admin());
        $this->get("/admin/forms/{$form->id}/build")->assertOk()->assertSee('Hidden or live value')->assertSee('Address (with lookup)')
            ->assertSee('Value comes from');
    }
}
