<?php

namespace App\Filament\Resources\Sites;

use App\Filament\Resources\Sites\Pages\CreateSite;
use App\Filament\Resources\Sites\Pages\EditSite;
use App\Filament\Resources\Sites\Pages\ListSites;
use App\Models\Form;
use App\Models\Site;
use App\Services\Forms\SiteBranding;
use App\Services\Reports\NotifuseClient;
use App\Support\CurrentWorkspace;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** The websites Martin runs. Forms are shown on them, and emails go out in their name. */
class SiteResource extends Resource
{
    protected static ?string $model = Site::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('workspace_id', CurrentWorkspace::id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Website')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(120),
                TextInput::make('slug')->label('Short name for links')->maxLength(60)->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('workspace_id', CurrentWorkspace::id()))
                    ->helperText('Made from the name if left blank. Used in form links, e.g. ?site=spiritualjourneywork-com.'),
                Textarea::make('domains')->label('Web addresses that may show its forms')->rows(2)
                    ->helperText('One per line, for example cutmyutilitybills.com. With or without www.; secure (https) sites only.')
                    ->rule(fn () => function ($attr, $value, $fail) {
                        foreach (preg_split('/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $site) {
                            if (! Form::origin($site)) {
                                $fail('"'.$site.'" is not a secure (https) web address.');
                            }
                        }
                    }),
            ]),
            Section::make('Branding from the brain')->columns(2)
                ->description('The website\'s brand item in your brain gives its forms their colour, fonts and logo. Anything typed under Look below wins.')
                ->headerActions([Action::make('fetchBrand')->label('Fetch now')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (?Site $record) => (bool) $record?->brain_item_id)
                    ->action(function (Site $record) {
                        $ok = app(SiteBranding::class)->refresh($record);
                        Notification::make()->title($ok ? 'Branding fetched from the brain' : 'Could not fetch the branding')
                            ->body($ok ? null : $record->brain_error)->{$ok ? 'success' : 'danger'}()->send();
                    })])
                ->schema([
                    TextInput::make('brain_item_id')->label('Brand item number in the brain')->numeric()->minValue(1)->prefix('#')
                        ->helperText('For example 99 for martinpavion.com\'s Visual Identity. Fetched again every night.'),
                    Text::make(fn (?Site $record) => new HtmlString(self::brainSummary($record))),
                ]),
            Section::make('Look')->description('Leave blank to use the brain\'s branding (or each form\'s own look where there is none).')->columns(3)->schema([
                TextInput::make('logo_url')->label('Logo web address')->url()->maxLength(250),
                ColorPicker::make('brand_colour')->label('Brand colour')->regex('/^#[0-9a-fA-F]{6}$/'),
                Select::make('font')->label('Font')->options(Site::fontOptions())->placeholder('Device default'),
                Select::make('look')->label('Style')->options(Site::LOOKS)->placeholder('Standard')
                    ->helperText('Hand-drawn sketch: cream paper, ink outlines and handwritten headings and buttons.'),
                Select::make('motion')->label('Animation')->options(Site::MOTIONS)->placeholder('Subtle')
                    ->helperText('Movement between steps and on hover and click. Never shown to people whose device asks for less motion.'),
            ]),
            Section::make('Booking')->description('Where booking buttons on this website\'s pages go.')->schema([
                TextInput::make('booking_url')->label('Booking link')->maxLength(500)->placeholder('https://')
                    ->rule('regex:#^https://[^\s<>"\']+$#')->validationMessages(['regex' => 'The booking link must start with https://'])
                    ->helperText('The web address people open to choose a time. One page can use a different link.'),
            ]),
            Section::make('Emails to people who fill in its forms')->description('Thank-you, upload-link and reminder emails, sent through Resend.')->columns(3)->schema([
                TextInput::make('from_name')->label('From name')->maxLength(120),
                TextInput::make('from_email')->label('From address')->email()->maxLength(200)
                    ->helperText('Must be on a domain verified in Resend. Blank uses the default under Settings.'),
                TextInput::make('reply_to')->label('Replies go to')->email()->maxLength(200),
            ]),
            Section::make('Newsletter (Notifuse)')->columns(2)
                ->description('This website\'s own Notifuse workspace. People who tick a newsletter box on this website join it. Leave blank to use the workspace under Settings.')
                ->headerActions([Action::make('checkNotifuse')->label('Check Notifuse')->icon(Heroicon::OutlinedEnvelope)
                    ->visible(fn (?Site $record) => filled($record?->notifuse_workspace_id))
                    ->action(function (Site $record) {
                        try {
                            Notification::make()->success()->title(app(NotifuseClient::class)->check($record))->send();
                        } catch (\Throwable $e) {
                            Notification::make()->danger()->title('Notifuse did not answer')->body($e->getMessage())->send();
                        }
                    })])
                ->schema([
                    TextInput::make('notifuse_workspace_id')->label('Workspace id')->maxLength(120)->helperText('Save before pressing "Check Notifuse".'),
                    TextInput::make('notifuse_api_key')->label('API key')->password()->revealable()->maxLength(2000)
                        ->formatStateUsing(fn () => null)->dehydrated(fn (?string $state) => filled($state))
                        ->helperText(fn (?Site $record) => filled($record?->notifuse_api_key) ? 'A key is saved. Leave blank to keep it.' : 'Leave blank to use the key under Settings.'),
                ]),
            Section::make('Privacy')->description('Shown in each form\'s footer and privacy notice, unless a form sets its own.')->columns(3)->schema([
                TextInput::make('controller_name')->label('Responsible for the data')->maxLength(200),
                TextInput::make('controller_details')->label('Company number and address')->maxLength(250),
                TextInput::make('privacy_email')->label('Privacy contact email')->email()->maxLength(200),
            ]),
        ]);
    }

    /** What the brain gave, in a line or two. */
    public static function brainSummary(?Site $site): string
    {
        if (! $site?->brain_item_id) {
            return '<span style="color:#71717a">Not linked to the brain.</span>';
        }
        $b = $site->brain_brand ?? [];
        $bits = array_filter([
            isset($b['colour']) ? 'Colour <span style="display:inline-block;width:12px;height:12px;border-radius:3px;vertical-align:-1px;background:'.e($b['colour']).'"></span> '.e($b['colour']) : null,
            isset($b['heading_font']) ? 'Headings '.e($b['heading_font']) : null,
            isset($b['body_font']) ? 'Text '.e($b['body_font']) : null,
            isset($b['logo']) ? 'Logo found' : null,
            isset($b['style']) ? 'Style '.e($b['style']) : null,
        ]);
        $when = $site->brain_synced_at ? ' Fetched '.e($site->brain_synced_at->diffForHumans()).'.' : ' Not fetched yet.';
        $error = $site->brain_error ? '<br><span style="color:#b42318">'.e($site->brain_error).'</span>' : '';

        return ($bits ? implode(' · ', $bits).'.' : 'Nothing found yet.').$when.$error;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('domains')->label('Web addresses')->formatStateUsing(fn ($state) => preg_replace('/\s+/', ', ', trim((string) $state))),
                TextColumn::make('forms_count')->counts('forms')->label('Main website of'),
                TextColumn::make('shared_forms_count')->counts('sharedForms')->label('Also shows'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSites::route('/'), 'create' => CreateSite::route('/create'), 'edit' => EditSite::route('/{record}/edit')];
    }
}
