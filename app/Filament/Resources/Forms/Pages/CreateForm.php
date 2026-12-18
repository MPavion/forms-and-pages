<?php

namespace App\Filament\Resources\Forms\Pages;

use App\Filament\Resources\Forms\FormResource;
use App\Models\Site;
use App\Services\Forms\FormSchema;
use App\Services\Forms\FormScoring;
use App\Services\Forms\FormTemplates;
use App\Support\CurrentWorkspace;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/** A new form starts from a template and belongs to a website; it then opens in the builder. */
class CreateForm extends CreateRecord
{
    protected static string $resource = FormResource::class;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Name (only you see this)')->required()->maxLength(120),
            Select::make('site_id')->label('Website')->required()->helperText('The website this form is for.')
                ->relationship('site', 'name', fn (Builder $query) => $query->where('workspace_id', CurrentWorkspace::id()))
                ->default(fn () => ($ids = Site::where('workspace_id', CurrentWorkspace::id())->pluck('id'))->count() === 1 ? $ids->first() : null),
            Select::make('template')->label('Start from')->options(FormTemplates::LIST)->default('enquiry')->required(),
        ]);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $t = FormTemplates::get($data['template'] ?? 'enquiry');
        unset($data['template']);

        return $data + ['workspace_id' => CurrentWorkspace::id(), 'headline' => $t['headline'], 'intro' => $t['intro'],
            'thank_you' => $t['thank_you'], 'steps' => FormSchema::clean($t['steps']), 'scoring' => FormScoring::clean($t['scoring'] ?? null)];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('build', ['record' => $this->getRecord()]);
    }
}
