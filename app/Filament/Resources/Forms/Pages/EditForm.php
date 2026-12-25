<?php

namespace App\Filament\Resources\Forms\Pages;

use App\Filament\Resources\Forms\FormResource;
use App\Models\Form;
use App\Services\Forms\FormBuilder;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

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
                ->requiresConfirmation()->modalDescription(function (Form $record) {
                    $look = FormBuilder::warnings($record, $record->steps ?? [], $record->scoring);

                    return new HtmlString('Saves your changes and makes these questions live. People part way through keep the questions they started with.'
                        .($look ? '<br><br><strong>Worth a look first:</strong><ul style="list-style:disc;margin:.3rem 0 0 1.2rem;text-align:left"><li>'.implode('</li><li>', array_map('e', $look)).'</li></ul>' : ''));
                })
                ->action(function (Form $record) {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    $version = $record->refresh()->publish(auth()->user());
                    Notification::make()->success()->title('Published as version '.$version->number)->send();
                }),
            Action::make('emails')->label('Emails')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                ->url(fn (Form $record) => route('admin.forms.emails', $record), true),
            Action::make('open')->label('Open form')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->visible(fn (Form $record) => $record->isPublished())->url(fn (Form $record) => $record->publicUrl(), true),
            FormResource::duplicateAction(),
        ];
    }
}
