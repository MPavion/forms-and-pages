<?php

namespace App\Filament\Resources\LandingPages\Pages;

use App\Filament\Resources\LandingPages\LandingPageResource;
use App\Models\LandingPage;
use App\Services\Forms\LandingContent;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class EditLandingPage extends EditRecord
{
    protected static string $resource = LandingPageResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Landing page: '.$this->getRecord()->form->name;
    }

    /** The repeater for lines needs each one as a row. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $c = LandingContent::clean($data['content'] ?? []);
        $c['bullets'] = array_map(fn ($b) => ['text' => $b], $c['bullets']);

        return ['content' => $c] + $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ['content' => LandingContent::clean($data['content'] ?? [])];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Save and preview')->icon(Heroicon::OutlinedEye)->color('gray')
                ->action(function (LandingPage $record) {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    $this->js('window.open('.json_encode(route('admin.pages.preview', $record)).", '_blank')");
                }),
            Action::make('open')->label('Open live page')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->visible(fn (LandingPage $record) => $record->isLive())->url(fn (LandingPage $record) => $record->url(), true),
            Action::make('unpublish')->label('Take offline')->color('danger')->requiresConfirmation()
                ->visible(fn (LandingPage $record) => $record->isPublished())
                ->action(function (LandingPage $record) {
                    $record->unpublish();
                    Notification::make()->success()->title('The page is offline')->body('The form itself is still live.')->send();
                }),
            Action::make('publish')->label('Publish')->icon(Heroicon::OutlinedRocketLaunch)->requiresConfirmation()
                ->modalDescription('Saves the page and makes it live for everyone with the link.')
                ->action(function (LandingPage $record) {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    $record->refresh();
                    if ($problems = $record->problems()) {
                        Notification::make()->warning()->title('Not published yet')->body(new HtmlString(implode('<br>', array_map('e', $problems))))->persistent()->send();

                        return;
                    }
                    $record->publish(auth()->user());
                    Notification::make()->success()->title('The page is live')->body($record->url())->persistent()->send();
                }),
        ];
    }
}
