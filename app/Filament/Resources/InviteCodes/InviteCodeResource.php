<?php

namespace App\Filament\Resources\InviteCodes;

use App\Filament\Resources\InviteCodes\Pages\ManageInviteCodes;
use App\Models\Form;
use App\Models\InviteCode;
use App\Support\CurrentWorkspace;
use App\Support\WorkingDays;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Invitation codes for paid order forms. A code makes the whole order free. Personal codes work once;
 * shared codes (for a group or a test) as often as allowed. Add ?code=THE-CODE to a link to apply it for them.
 */
class InviteCodeResource extends Resource
{
    protected static ?string $model = InviteCode::class;

    protected static ?string $modelLabel = 'invitation code';

    protected static ?string $navigationLabel = 'Invitation codes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?int $navigationSort = 4;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('workspace_id', CurrentWorkspace::id());
    }

    /** Forms in this workspace that take orders. */
    public static function orderForms(): array
    {
        return Form::where('workspace_id', CurrentWorkspace::id())->get()
            ->filter(fn (Form $f) => collect((array) $f->steps)->flatMap(fn ($s) => $s['fields'] ?? [])->contains('type', 'order'))
            ->pluck('name', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('label')->label('Who or what it is for')->required()->maxLength(120)->placeholder('Joe\'s Bakery, LinkedIn')->columnSpanFull(),
            TextInput::make('code')->label('Code')->maxLength(40)->placeholder('Leave empty to make one')
                ->helperText('Letters and numbers; spaces and dashes are ignored.')->visibleOn('create')
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                    if (filled($value) && strlen(InviteCode::normalise((string) $value)) < 6) {
                        $fail('Use at least 6 letters or numbers.');
                    } elseif (filled($value) && InviteCode::where('code_hash', InviteCode::hash((string) $value))->exists()) {
                        $fail('That code already exists.');
                    }
                }),
            Select::make('form_id')->label('Order form')->options(fn () => self::orderForms())->placeholder('Any order form'),
            TextInput::make('max_uses')->label('How many times it can be used')->numeric()->minValue(1)->maxValue(100000)->default(1)
                ->helperText('1 for a personal code. Empty for no limit.'),
            DateTimePicker::make('expires_at')->label('Stops working on')->seconds(false)
                ->default(fn () => WorkingDays::endAfter(now(), InviteCode::DEFAULT_WORKING_DAYS)->setTimezone(config('app.timezone')))
                ->helperText('Normally 3 working days (weekends and bank holidays skipped). Empty for no end.'),
            Toggle::make('active')->label('Works')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('label')->label('For')->searchable(),
                TextColumn::make('code')->copyable()->fontFamily('mono'),
                TextColumn::make('form.name')->label('Form')->placeholder('Any order form'),
                TextColumn::make('uses')->label('Used')->formatStateUsing(fn (InviteCode $record) => $record->uses.' of '.($record->max_uses ?? 'no limit')),
                TextColumn::make('expires_at')->label('Stops')->dateTime('j M Y')->placeholder('Never'),
                IconColumn::make('active')->label('Works')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageInviteCodes::route('/')];
    }
}
