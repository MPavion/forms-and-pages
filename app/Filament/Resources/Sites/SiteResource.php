<?php

namespace App\Filament\Resources\Sites;

use App\Filament\Resources\Sites\Pages\CreateSite;
use App\Filament\Resources\Sites\Pages\EditSite;
use App\Filament\Resources\Sites\Pages\ListSites;
use App\Models\Form;
use App\Models\Site;
use App\Support\CurrentWorkspace;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
            Section::make('Emails to people who fill in its forms')->description('Thank-you, upload-link and reminder emails, sent through Resend.')->columns(3)->schema([
                TextInput::make('from_name')->label('From name')->maxLength(120),
                TextInput::make('from_email')->label('From address')->email()->maxLength(200)
                    ->helperText('Must be on a domain verified in Resend. Blank uses the default under Settings.'),
                TextInput::make('reply_to')->label('Replies go to')->email()->maxLength(200),
            ]),
            Section::make('Privacy')->description('Shown in each form\'s footer and privacy notice, unless a form sets its own.')->columns(3)->schema([
                TextInput::make('controller_name')->label('Responsible for the data')->maxLength(200),
                TextInput::make('controller_details')->label('Company number and address')->maxLength(250),
                TextInput::make('privacy_email')->label('Privacy contact email')->email()->maxLength(200),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('domains')->label('Web addresses')->formatStateUsing(fn ($state) => preg_replace('/\s+/', ', ', trim((string) $state))),
                TextColumn::make('forms_count')->counts('forms')->label('Forms'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSites::route('/'), 'create' => CreateSite::route('/create'), 'edit' => EditSite::route('/{record}/edit')];
    }
}
