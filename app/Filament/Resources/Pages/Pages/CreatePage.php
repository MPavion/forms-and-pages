<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use App\Models\Form;
use App\Models\Page;
use App\Models\Site;
use App\Services\Pages\PageTemplates;
use App\Support\CurrentWorkspace;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A new page starts from a template, a copy of another page, or blank, and opens in the builder. */
class CreatePage extends CreateRecord
{
    protected static string $resource = PageResource::class;

    protected static bool $canCreateAnother = false;

    public function form(Schema $schema): Schema
    {
        $templates = PageTemplates::options();

        return $schema->components([
            TextInput::make('name')->label('Name (only you see this)')->required()->maxLength(120)->helperText('Its web address is made from this. You can change it later.'),
            Select::make('site_id')->label('Website')->required()->helperText('The page takes this website\'s colours, fonts and logo.')
                ->relationship('site', 'name', fn (Builder $query) => $query->where('workspace_id', CurrentWorkspace::id()))
                ->default(fn () => ($ids = Site::where('workspace_id', CurrentWorkspace::id())->pluck('id'))->count() === 1 ? $ids->first() : null),
            Radio::make('start')->label('Start from')->live()->required()->default('quiz')->columnSpanFull()
                ->options(array_map(fn ($t) => $t['label'], $templates) + ['blank' => 'A blank page', 'copy' => 'A copy of one of my pages'])
                ->descriptions(array_map(fn ($t) => $t['help'], $templates)),
            Select::make('form')->label('Form to show on it')->searchable()->helperText('You can choose or change it later in the builder.')
                ->options(fn () => Form::where('workspace_id', CurrentWorkspace::id())->orderBy('name')->pluck('name', 'slug'))
                ->visible(fn (Get $get) => in_array($get('start'), ['quiz', 'lead_magnet'], true)),
            Select::make('copy_of')->label('Page to copy')->searchable()
                ->options(fn () => Page::where('workspace_id', CurrentWorkspace::id())->orderBy('name')->pluck('name', 'id'))
                ->visible(fn (Get $get) => $get('start') === 'copy')->required(fn (Get $get) => $get('start') === 'copy'),
        ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $content = $data['start'] === 'copy'
            ? Page::where('workspace_id', CurrentWorkspace::id())->findOrFail($data['copy_of'])->content
            : PageTemplates::make($data['start'], $data['form'] ?? null);

        return Page::create(['workspace_id' => CurrentWorkspace::id(), 'site_id' => $data['site_id'], 'name' => $data['name'], 'content' => $content]);
    }

    protected function getRedirectUrl(): string
    {
        return PageResource::getUrl('build', ['record' => $this->getRecord()]);
    }
}
