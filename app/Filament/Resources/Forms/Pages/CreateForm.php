<?php

namespace App\Filament\Resources\Forms\Pages;

use App\Filament\Resources\Forms\FormResource;
use App\Models\Form;
use App\Models\Site;
use App\Services\Forms\FormSchema;
use App\Support\CurrentWorkspace;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A new form starts blank or as a copy of one of your forms (Martin, 2026-12-18: forms first, templates later
 * from forms). It belongs to a website and then opens in the builder.
 */
class CreateForm extends CreateRecord
{
    protected static string $resource = FormResource::class;

    protected static bool $canCreateAnother = false;

    public function form(Schema $schema): Schema
    {
        $forms = Form::where('workspace_id', CurrentWorkspace::id())->orderBy('name')->pluck('name', 'id');

        return $schema->components([
            TextInput::make('name')->label('Name (only you see this)')->required()->maxLength(120),
            Select::make('site_id')->label('Website')->required()->helperText('The website this form is for. You can add more websites later in Settings.')
                ->relationship('site', 'name', fn (Builder $query) => $query->where('workspace_id', CurrentWorkspace::id()))
                ->default(fn () => ($ids = Site::where('workspace_id', CurrentWorkspace::id())->pluck('id'))->count() === 1 ? $ids->first() : null),
            Select::make('category')->label('Type of form')->options(Form::CATEGORIES)->default('other')->required()->selectablePlaceholder(false),
            Radio::make('start')->label('Start from')->live()->required()->default('blank')
                ->options(['blank' => 'A blank form', 'copy' => 'A copy of one of my forms'])
                ->disableOptionWhen(fn (string $value) => $value === 'copy' && $forms->isEmpty()),
            Select::make('copy_of')->label('Form to copy')->options($forms)->searchable()
                ->visible(fn (Get $get) => $get('start') === 'copy')->required(fn (Get $get) => $get('start') === 'copy')
                ->helperText('Questions, scoring, look and settings are copied. Entries are not.'),
        ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $source = ($data['start'] ?? 'blank') === 'copy' && ! empty($data['copy_of'])
            ? Form::where('workspace_id', CurrentWorkspace::id())->find($data['copy_of']) : null;

        if ($source) {
            $copy = $source->duplicate($data['name']);
            if ((int) $copy->site_id !== (int) $data['site_id']) {
                $copy->update(['site_id' => $data['site_id']]);
                $copy->sites()->detach($data['site_id']); // the new main website is not also an extra one
            }
            $copy->update(['category' => $data['category'] ?? $copy->category]);

            return $copy;
        }

        return Form::create([
            'workspace_id' => CurrentWorkspace::id(), 'site_id' => $data['site_id'], 'name' => $data['name'], 'category' => $data['category'] ?? 'other',
            'headline' => $data['name'], 'intro' => null, 'thank_you' => 'Thank you. We have your answers.',
            'steps' => FormSchema::clean([['title' => 'Step 1', 'fields' => [['key' => 'first_name', 'type' => 'text', 'label' => 'First name', 'required' => true]]]]),
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('build', ['record' => $this->getRecord()]);
    }
}
