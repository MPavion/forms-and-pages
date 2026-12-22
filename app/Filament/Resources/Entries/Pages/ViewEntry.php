<?php

namespace App\Filament\Resources\Entries\Pages;

use App\Filament\Resources\Entries\EntryResource;
use App\Models\Entry;
use App\Services\Forms\EntryRetention;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Throwable;

class ViewEntry extends ViewRecord
{
    protected static string $resource = EntryResource::class;

    protected function getHeaderActions(): array
    {
        $private = fn (Entry $record) => $record->form->private_answers;

        return [
            Action::make('session')->label('Last session date')->icon(Heroicon::OutlinedCalendarDays)->color('gray')->visible($private)
                ->modalDescription('The time this entry is kept is counted from this date. Set it again if they book more sessions.')
                ->fillForm(fn (Entry $record) => ['date' => $record->last_session_on ?? today(), 'everywhere' => true])
                ->schema([
                    DatePicker::make('date')->label('Date of their last session')->required()->maxDate(today()),
                    Toggle::make('everywhere')->label('Also set it on their other private forms')->helperText('Finds entries with the same email address.'),
                ])
                ->action(function (array $data, Entry $record, EntryRetention $retention) {
                    $n = $retention->setLastSession($record, Carbon::parse($data['date']), (bool) $data['everywhere']);
                    $record->refresh();
                    Notification::make()->success()->title('Saved on '.$n.($n === 1 ? ' entry' : ' entries'))->send();
                }),
            Action::make('hold')->label('Put on hold')->icon(Heroicon::OutlinedPause)->color('gray')
                ->visible(fn (Entry $record) => $private($record) && ! $record->hold_reason)
                ->modalDescription('Keeps this entry past its time, for example for a complaint, a claim, an insurer or a safeguarding concern.')
                ->schema([
                    TextInput::make('reason')->label('Why')->required()->maxLength(300),
                    DatePicker::make('until')->label('Look at it again on')->required()->minDate(today()->addDay()),
                ])
                ->action(function (array $data, Entry $record, EntryRetention $retention) {
                    $retention->hold($record, $data['reason'], Carbon::parse($data['until']));
                    Notification::make()->success()->title('On hold')->send();
                }),
            Action::make('release')->label('End the hold')->icon(Heroicon::OutlinedPlay)->color('gray')
                ->visible(fn (Entry $record) => $private($record) && filled($record->hold_reason))
                ->requiresConfirmation()->modalDescription('It will be deleted when its time is up, after a fresh notice.')
                ->action(function (Entry $record, EntryRetention $retention) {
                    $retention->release($record);
                    Notification::make()->success()->title('Hold ended')->send();
                }),
            Action::make('delete')->label('Delete')->icon(Heroicon::OutlinedTrash)->color('danger')
                ->visible(fn (Entry $record) => $private($record) && ! $record->hold_reason)
                ->requiresConfirmation()->modalHeading('Delete this entry for good?')->modalDescription('The answers and any documents are deleted and can\'t be brought back.')
                ->action(function (Entry $record, EntryRetention $retention) {
                    try {
                        $retention->delete($record, 'admin', auth()->user());
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->danger()->title('It could not be deleted')->body('It is still there. Please try again.')->send();

                        return;
                    }
                    Notification::make()->success()->title('Entry deleted')->send();
                    $this->redirect(EntryResource::getUrl('index'));
                }),
        ];
    }

    public function getTitle(): string
    {
        /** @var Entry $entry */
        $entry = $this->getRecord();

        return $entry->form->name.': '.$entry->statusLabel();
    }
}
