<?php

namespace App\Filament\Resources\Forms\Pages;

use App\Filament\Resources\Forms\FormResource;
use App\Models\Form;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditForm extends EditRecord
{
    protected static string $resource = FormResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('build')->label('Open the builder')->icon(Heroicon::OutlinedPencilSquare)
                ->url(fn (Form $record) => FormResource::getUrl('build', ['record' => $record])),
            Action::make('publish')->label('Publish')->icon(Heroicon::OutlinedRocketLaunch)
                ->visible(fn (Form $record) => $record->hasUnpublishedChanges())
                ->requiresConfirmation()->modalDescription('Saves your changes and makes these questions live. People part way through keep the questions they started with.')
                ->action(function (Form $record) {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    $version = $record->refresh()->publish(auth()->user());
                    Notification::make()->success()->title('Published as version '.$version->number)->send();
                }),
            Action::make('open')->label('Open form')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->visible(fn (Form $record) => $record->isPublished())->url(fn (Form $record) => $record->publicUrl(), true),
            FormResource::duplicateAction(),
        ];
    }
}
