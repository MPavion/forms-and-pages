<?php

namespace App\Filament\Pages;

use App\Models\AiUsage;
use App\Models\ReportGuide;
use App\Models\Setting;
use App\Models\Workspace;
use App\Services\Forms\Bookings;
use App\Services\Reports\NotifuseClient;
use App\Support\CurrentWorkspace;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Keys and defaults, entered here so they are stored encrypted and never sit in a config file. */
class SettingsPage extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected string $view = 'filament.pages.settings';

    protected static ?string $slug = 'settings';

    protected static ?string $title = 'Settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 9;

    public const SECRET_KEYS = ['resend_api_key', 'companies_house_key', 'anthropic_api_key', 'gemini_api_key', 'openai_api_key', 'brain_token', 'notifuse_api_key', 'turnstile_secret', 'leads_report_key', 'stripe_secret_key', 'stripe_webhook_secret', 'bookings_token'];

    public const PLAIN_KEYS = ['mail_from_email', 'mail_from_name', 'public_domain', 'operator_details', 'ai_default_provider', 'ai_monthly_cap_gbp', 'brain_url',
        'notifuse_url', 'notifuse_workspace_id', 'notifuse_field', 'turnstile_site_key', 'leads_url', 'stripe_publishable_key', 'bookings_url', 'bookings_service_id', 'bookings_provider_id'];

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'mail_from_email' => Setting::get('mail_from_email'), 'mail_from_name' => Setting::get('mail_from_name'),
            'public_domain' => Setting::get('public_domain'), 'operator_details' => Setting::get('operator_details'),
            'ai_default_provider' => Setting::get('ai_default_provider') ?: 'anthropic', 'ai_monthly_cap_gbp' => AiUsage::capGbp(),
            'brain_url' => Setting::get('brain_url'), 'notifuse_url' => Setting::get('notifuse_url'),
            'notifuse_workspace_id' => Setting::get('notifuse_workspace_id'), 'notifuse_field' => NotifuseClient::field(),
            'pdf_enabled' => (bool) Setting::get('pdf_enabled'), 'turnstile_site_key' => Setting::get('turnstile_site_key'),
            'leads_url' => Setting::get('leads_url'), 'stripe_publishable_key' => Setting::get('stripe_publishable_key'),
            'bookings_url' => Setting::get('bookings_url'), 'bookings_service_id' => Setting::get('bookings_service_id'), 'bookings_provider_id' => Setting::get('bookings_provider_id'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $saved = fn (string $key) => filled(Setting::get($key)) ? 'Saved. Leave empty to keep it.' : 'Not set yet.';

        return $schema->statePath('data')->components([
            Section::make('Email (Resend)')->columns(2)->description('Thank-you, upload-link and reminder emails. Each website can set its own sender.')->components([
                TextInput::make('resend_api_key')->label('Resend API key')->password()->revealable()->helperText($saved('resend_api_key'))->columnSpanFull(),
                TextInput::make('mail_from_email')->label('Default from address')->email()->helperText('On a domain verified in Resend.'),
                TextInput::make('mail_from_name')->label('Default from name'),
            ]),
            Section::make('Spam protection (Cloudflare Turnstile)')->columns(2)
                ->description('Free. Usually invisible; it asks people to tick a box only when it is unsure. Get keys at dash.cloudflare.com > Turnstile > Add widget, with your form domain as the hostname.')
                ->components([
                    TextInput::make('turnstile_site_key')->label('Site key')->maxLength(100),
                    TextInput::make('turnstile_secret')->label('Secret key')->password()->revealable()->helperText($saved('turnstile_secret')),
                ]),
            Section::make('Company search')->components([
                TextInput::make('companies_house_key')->label('Companies House API key')->password()->revealable()
                    ->helperText('Free from developer.company-information.service.gov.uk. '.$saved('companies_house_key')),
            ]),
            Section::make('AI reports')->columns(2)
                ->description(fn () => 'Spent this month: £'.number_format(AiUsage::spentThisMonthGbp(), 2).' of £'.number_format(AiUsage::capGbp(), 2).'. Each form\'s report guide is under AI reports.')
                ->components([
                    Select::make('ai_default_provider')->label('Default AI')->options(ReportGuide::providers())->required()
                        ->helperText('Used by forms that do not choose their own.'),
                    TextInput::make('ai_monthly_cap_gbp')->label('Monthly limit (£)')->numeric()->minValue(0)->maxValue(1000)->required()
                        ->helperText('Once reached, reports wait until next month or until you raise it.'),
                    TextInput::make('anthropic_api_key')->label('Claude (Anthropic) API key')->password()->revealable()->helperText($saved('anthropic_api_key')),
                    TextInput::make('gemini_api_key')->label('Gemini (Google) API key')->password()->revealable()
                        ->helperText('On Google\'s free tier, Google may use what is sent to improve its products: test with made-up answers only. '.$saved('gemini_api_key')),
                    TextInput::make('openai_api_key')->label('ChatGPT (OpenAI) API key')->password()->revealable()->helperText($saved('openai_api_key')),
                    TextInput::make('brain_token')->label('Brain token')->password()->revealable()
                        ->helperText('From the brain\'s settings, so reports can read marking criteria. '.$saved('brain_token')),
                    TextInput::make('brain_url')->label('Brain address')->url()->placeholder(config('reports.brain_url'))->columnSpanFull(),
                    Toggle::make('pdf_enabled')->label('PDF reports')->inline(false)->columnSpanFull()
                        ->helperText('Needs Node, Puppeteer and Chrome on the server. Switch on only once they are installed; until then people use "Print" on their report page.'),
                ]),
            Section::make('Newsletter (Notifuse)')->columns(2)
                ->description('Finished surveys go to Notifuse for people who tick a form\'s newsletter box. All their surveys sit in one contact field, one section each. Choose the box and the list on each form\'s report guide.')
                ->components([
                    TextInput::make('notifuse_url')->label('Notifuse address')->url()->placeholder('https://mail.pavion.net'),
                    TextInput::make('notifuse_workspace_id')->label('Workspace id')->placeholder('ws_...'),
                    TextInput::make('notifuse_api_key')->label('API key')->password()->revealable()->helperText($saved('notifuse_api_key')),
                    Select::make('notifuse_field')->label('Contact field for the surveys')->options(array_combine(NotifuseClient::FIELDS, NotifuseClient::FIELDS))
                        ->required()->helperText('A JSON field not used for anything else.'),
                ]),
            Section::make('Order forms (Martin\'s Leads and Stripe)')->columns(2)
                ->description('For forms with an "Order and payment" question, such as the Cut My Utility Bills report. Leads finds "Is this your business?" matches and makes the report; Stripe takes the card payment inside the form.')
                ->components([
                    TextInput::make('leads_url')->label('Martin\'s Leads address')->url()->placeholder('https://v2.martinsleads.com'),
                    TextInput::make('leads_report_key')->label('Leads report request key')->password()->revealable()
                        ->helperText('In Leads: Reports > Report types > "Key for Forms and Pages". '.$saved('leads_report_key')),
                    TextInput::make('stripe_publishable_key')->label('Stripe publishable key')->placeholder('pk_live_...')
                        ->rule('regex:/^pk_(live|test)_[A-Za-z0-9]+$/'),
                    TextInput::make('stripe_secret_key')->label('Stripe secret key')->password()->revealable()
                        ->helperText('A restricted key with write access to Checkout Sessions is enough. '.$saved('stripe_secret_key')),
                    TextInput::make('stripe_webhook_secret')->label('Stripe webhook signing secret')->password()->revealable()->columnSpanFull()
                        ->helperText('Stripe > Developers > Webhooks: add https://formsandpages.com/f/stripe/webhook with the event checkout.session.completed, then paste its signing secret (whsec_...). '.$saved('stripe_webhook_secret')),
                ]),
            Section::make('Booking calendar (Easy!Appointments)')->columns(2)
                ->description('For forms with an "Appointment time" question. People upload their documents, then choose a free time, and the booking goes straight into your calendar. Save the address and token first, then press "Check booking calendar" to see the numbers to enter.')
                ->components([
                    TextInput::make('bookings_url')->label('Booking calendar address')->url()->placeholder('https://bookings.pavion.net'),
                    TextInput::make('bookings_token')->label('API token')->password()->revealable()
                        ->helperText('In Easy!Appointments: Settings > Integrations > API. '.$saved('bookings_token')),
                    TextInput::make('bookings_service_id')->label('Service number')->integer()->minValue(1),
                    TextInput::make('bookings_provider_id')->label('Person number')->integer()->minValue(1)->helperText('Whose calendar it goes in.'),
                ]),
            Section::make('Public pages')->columns(2)->components([
                TextInput::make('public_domain')->label('Form domain')->placeholder('formsandpages.com')->helperText('Form links and embed scripts use this address.'),
                Textarea::make('operator_details')->label('Company line on the front page')->rows(2)
                    ->helperText('UK company websites must show the company name, number and registered address.'),
            ]),
        ]);
    }

    public function save(): void
    {
        $d = $this->form->getState();
        foreach (self::PLAIN_KEYS as $key) {
            Setting::put($key, filled($d[$key] ?? null) ? trim((string) $d[$key]) : null);
        }
        Setting::put('pdf_enabled', ! empty($d['pdf_enabled']) ? '1' : null);
        foreach (self::SECRET_KEYS as $key) {
            if (filled($d[$key] ?? null)) {
                Setting::put($key, trim((string) $d[$key]));
            }
        }
        $this->form->fill(array_diff_key($d, array_flip(self::SECRET_KEYS)));
        Notification::make()->success()->title('Saved')->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('checkNotifuse')->label('Check Notifuse')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                ->visible(fn () => NotifuseClient::ready())
                ->action(function () {
                    try {
                        Notification::make()->success()->title(app(NotifuseClient::class)->check())->send();
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title('Notifuse did not answer')->body($e->getMessage())->send();
                    }
                }),
            Action::make('checkBookings')->label('Check booking calendar')->icon(Heroicon::OutlinedCalendarDays)->color('gray')
                ->visible(fn () => filled(Setting::get('bookings_url')) && filled(Setting::get('bookings_token')))
                ->action(function () {
                    try {
                        Notification::make()->success()->title('The booking calendar answered')->body(app(Bookings::class)->check())->persistent()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title('The booking calendar did not answer')->body($e->getMessage())->send();
                    }
                }),
            Action::make('brainKey')->label('New key for the brain')->icon(Heroicon::OutlinedKey)->color('gray')
                ->requiresConfirmation()->modalDescription('Makes a new key for Martin\'s brain and stops the old one working. Paste it into the brain under Admin > Connections > Forms and Pages straight away; it is shown only once. Any AI connected to the brain can then read forms and responses and make drafts (never publish).')
                ->action(function () {
                    $key = Workspace::findOrFail(CurrentWorkspace::id())->newBrainKey();
                    Notification::make()->success()->title('New brain key')->body($key)->persistent()->send();
                }),
            Action::make('plannerKey')->label('New key for YEUK Marketing')->icon(Heroicon::OutlinedKey)->color('gray')
                ->requiresConfirmation()->modalDescription('Makes a new key for YEUK Marketing and stops the old one working. Paste it into YEUK under Settings straight away; it is shown only once. With it YEUK can draft forms and landing pages and see how many people started and finished. It can never publish, or see names, emails or answers.')
                ->action(function () {
                    $key = Workspace::findOrFail(CurrentWorkspace::id())->newPlannerKey();
                    Notification::make()->success()->title('New YEUK Marketing key')->body($key)->persistent()->send();
                }),
            Action::make('apiKey')->label('New API key for Leads')->icon(Heroicon::OutlinedKey)->color('gray')
                ->requiresConfirmation()->modalDescription('Makes a new key and stops the old one working. Paste the new key into Martin\'s Leads straight away; it is shown only once.')
                ->action(function () {
                    $key = Workspace::findOrFail(CurrentWorkspace::id())->newApiKey();
                    Notification::make()->success()->title('New API key')->body($key)->persistent()->send();
                }),
        ];
    }
}
