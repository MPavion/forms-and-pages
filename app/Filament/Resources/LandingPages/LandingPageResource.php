<?php

namespace App\Filament\Resources\LandingPages;

use App\Filament\Resources\LandingPages\Pages\CreateLandingPage;
use App\Filament\Resources\LandingPages\Pages\EditLandingPage;
use App\Filament\Resources\LandingPages\Pages\ListLandingPages;
use App\Models\Form;
use App\Models\LandingPage;
use App\Services\Forms\LandingContent;
use App\Support\CurrentWorkspace;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Landing pages: one per form. YEUK Marketing drafts most of them; Martin edits, previews and publishes here. */
class LandingPageResource extends Resource
{
    protected static ?string $model = LandingPage::class;

    protected static ?string $modelLabel = 'landing page';

    // "Pages" is the page builder; these are the simple one-per-form introductions.
    protected static ?string $navigationLabel = 'Form intro pages';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereHas('form', fn (Builder $query) => $query->where('workspace_id', CurrentWorkspace::id()));
    }

    public static function form(Schema $schema): Schema
    {
        $max = LandingContent::TEXT;

        return $schema->columns(1)->components([
            Section::make('Page')->columns(2)->schema([
                Select::make('form_id')->label('Form it introduces')->required()->searchable()->columnSpanFull()
                    ->options(fn () => Form::where('workspace_id', CurrentWorkspace::id())->whereDoesntHave('landingPage')->orderBy('name')->pluck('name', 'id'))
                    ->visibleOn('create'),
                TextInput::make('content.headline')->label('Headline')->required()->maxLength($max['headline'])->columnSpanFull(),
                Textarea::make('content.subhead')->label('Line under the headline')->rows(2)->maxLength($max['subhead'])->columnSpanFull(),
                TextInput::make('content.cta')->label('Button')->maxLength($max['cta'])->placeholder('Start'),
            ]),
            Section::make('What it says')->schema([
                Textarea::make('content.for_who')->label('Who it is for')->rows(3)->maxLength($max['for_who']),
                Repeater::make('content.bullets')->label('What people will get')->maxItems(LandingContent::MAX_BULLETS)->defaultItems(0)->addActionLabel('Add a line')
                    ->schema([TextInput::make('text')->hiddenLabel()->required()->maxLength(240)]),
                Textarea::make('content.about')->label('About it')->rows(5)->maxLength($max['about'])->helperText('Leave an empty line between paragraphs.'),
                Repeater::make('content.faq')->label('Questions people ask')->maxItems(LandingContent::MAX_FAQ)->defaultItems(0)->addActionLabel('Add a question')
                    ->schema([TextInput::make('q')->label('Question')->required()->maxLength(200), Textarea::make('a')->label('Answer')->required()->rows(2)->maxLength(1000)]),
                Textarea::make('content.disclaimer')->label('Disclaimer')->rows(3)->maxLength($max['disclaimer'])->default(LandingContent::DISCLAIMER)
                    ->helperText('Needed for self-assessments. Pages about hypnosis need your full hypnotherapy wording.'),
            ]),
            Section::make('Picture')->description('Optional. Also shown when the link is shared on social media.')->columns(2)->schema([
                TextInput::make('content.image_url')->label('Picture web address')->url()->startsWith('https://')->maxLength($max['image_url']),
                TextInput::make('content.image_alt')->label('What the picture shows')->maxLength($max['image_alt'])->helperText('For people who cannot see it.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('form.name')->label('Form')->searchable(),
                TextColumn::make('form.site.name')->label('Website'),
                TextColumn::make('state')->label('State')->state(fn (LandingPage $record) => ucfirst($record->state()))->badge()
                    ->color(fn (LandingPage $record) => $record->isLive() ? 'success' : 'gray'),
                TextColumn::make('made_by_ai')->label('Drafted by')->formatStateUsing(fn (?string $state) => $state === 'yeuk' ? 'YEUK Marketing' : $state)->placeholder('You'),
                TextColumn::make('updated_at')->label('Changed')->since(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLandingPages::route('/'), 'create' => CreateLandingPage::route('/create'), 'edit' => EditLandingPage::route('/{record}/edit')];
    }
}
