<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Resources\Pages\Pages\BuildPage;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Models\Page;
use App\Support\CurrentWorkspace;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Pages made in the drag-and-drop page builder (Pages\BuildPage). Each belongs to a website and takes its look. */
class PageResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static ?string $slug = 'pages';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('workspace_id', CurrentWorkspace::id());
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('updated_at', 'desc')
            ->recordUrl(fn (Page $record) => self::getUrl('build', ['record' => $record]))
            ->emptyStateHeading('No pages yet')->emptyStateDescription('Press "New page" and pick a template to start from.')
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold')->description(fn (Page $record) => parse_url($record->url(), PHP_URL_PATH)),
                TextColumn::make('site.name')->label('Website'),
                TextColumn::make('state')->label('State')->state(fn (Page $record) => ucfirst($record->state()))->badge()
                    ->color(fn (Page $record) => $record->isPublished() ? 'success' : 'gray'),
                TextColumn::make('updated_at')->label('Changed')->since()->sortable(),
            ])
            ->recordActions([
                Action::make('build')->label('Build')->icon(Heroicon::OutlinedPencilSquare)->url(fn (Page $record) => self::getUrl('build', ['record' => $record])),
                Action::make('open')->label('Open')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                    ->visible(fn (Page $record) => $record->isPublished())->url(fn (Page $record) => $record->url(), true),
                self::duplicateAction(),
                DeleteAction::make()->modalDescription(fn (Page $record) => $record->isPublished()
                    ? 'This page is live. Its address will stop working straight away, and this can\'t be undone.' : 'This can\'t be undone.'),
            ]);
    }

    public static function duplicateAction(?\Closure $page = null): Action
    {
        $source = fn (?Page $record) => $page ? $page() : $record;

        return Action::make('duplicate')->label('Duplicate')->icon(Heroicon::OutlinedDocumentDuplicate)->color('gray')
            ->modalDescription('The copy starts as a draft with its own web address.')
            ->schema([TextInput::make('name')->label('Name of the copy')->required()->maxLength(120)])
            ->fillForm(fn (?Page $record) => ['name' => 'Copy of '.$source($record)->name])
            ->modalSubmitActionLabel('Duplicate')
            ->action(function (array $data, ?Page $record, $livewire) use ($source) {
                $copy = $source($record)->duplicate($data['name']);
                Notification::make()->success()->title('Copy made')->body('You are now editing the copy.')->send();
                $livewire->redirect(self::getUrl('build', ['record' => $copy]));
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListPages::route('/'), 'create' => CreatePage::route('/create'), 'build' => BuildPage::route('/{record}/build')];
    }
}
