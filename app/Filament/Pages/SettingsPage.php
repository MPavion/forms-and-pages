<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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

    public const SECRET_KEYS = ['resend_api_key', 'companies_house_key'];

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'mail_from_email' => Setting::get('mail_from_email'), 'mail_from_name' => Setting::get('mail_from_name'),
            'public_domain' => Setting::get('public_domain'), 'operator_details' => Setting::get('operator_details'),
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
            Section::make('Company search')->components([
                TextInput::make('companies_house_key')->label('Companies House API key')->password()->revealable()
                    ->helperText('Free from developer.company-information.service.gov.uk. '.$saved('companies_house_key')),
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
        foreach (['mail_from_email', 'mail_from_name', 'public_domain', 'operator_details'] as $key) {
            Setting::put($key, filled($d[$key] ?? null) ? trim((string) $d[$key]) : null);
        }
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
            Action::make('apiKey')->label('New API key for Leads')->icon(Heroicon::OutlinedKey)->color('gray')
                ->requiresConfirmation()->modalDescription('Makes a new key and stops the old one working. Paste the new key into Martin\'s Leads straight away; it is shown only once.')
                ->action(function () {
                    $key = Workspace::findOrFail(CurrentWorkspace::id())->newApiKey();
                    Notification::make()->success()->title('New API key')->body($key)->persistent()->send();
                }),
        ];
    }
}
