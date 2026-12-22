<?php

namespace App\Filament\Resources\LandingPages\Pages;

use App\Filament\Resources\LandingPages\LandingPageResource;
use App\Models\Form;
use App\Services\Forms\LandingContent;
use App\Support\CurrentWorkspace;
use Filament\Resources\Pages\CreateRecord;

class CreateLandingPage extends CreateRecord
{
    protected static string $resource = LandingPageResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        Form::where('workspace_id', CurrentWorkspace::id())->findOrFail($data['form_id']);

        return ['form_id' => $data['form_id'], 'content' => LandingContent::clean($data['content'] ?? [])];
    }

    protected function getRedirectUrl(): string
    {
        return LandingPageResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
