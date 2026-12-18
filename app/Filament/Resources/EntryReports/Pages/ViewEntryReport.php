<?php

namespace App\Filament\Resources\EntryReports\Pages;

use App\Filament\Resources\EntryReports\EntryReportResource;
use App\Jobs\WriteEntryReport;
use App\Models\EntryReport;
use App\Services\Reports\Humaniser;
use App\Services\Reports\ReportDesk;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewEntryReport extends ViewRecord
{
    protected static string $resource = EntryReportResource::class;

    public function getTitle(): string
    {
        /** @var EntryReport $report */
        $report = $this->getRecord();

        return 'Report: '.$report->entry->form->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')->label('Approve')->icon(Heroicon::OutlinedCheck)->color('success')
                ->visible(fn (EntryReport $record) => $record->status === 'held')
                ->requiresConfirmation()->modalDescription('They will see it on their private page, and get an email with the link if they typed their email address (8am to 8pm UK time).')
                ->action(function (EntryReport $record) {
                    app(ReportDesk::class)->approve($record, auth()->user());
                    Notification::make()->success()->title('Approved')->send();
                }),
            Action::make('edit')->label('Edit')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                ->visible(fn (EntryReport $record) => filled($record->title))
                ->fillForm(fn (EntryReport $record) => ['title' => $record->title, 'summary' => $record->summary, 'sections' => $record->sections,
                    'emails' => $record->emails()->where('status', 'waiting')->get(['id', 'subject', 'body'])->toArray()])
                ->schema([
                    TextInput::make('title')->required()->maxLength(200),
                    Textarea::make('summary')->rows(3)->maxLength(3000),
                    Repeater::make('sections')->required()->minItems(1)->schema([
                        TextInput::make('heading')->required()->maxLength(200),
                        Textarea::make('body')->required()->rows(8)->maxLength(20000),
                    ]),
                    Repeater::make('emails')->label('Follow-up emails not sent yet')->addable(false)->deletable(false)->reorderable(false)
                        ->visible(fn (EntryReport $record) => $record->emails()->where('status', 'waiting')->exists())
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('subject')->required()->maxLength(150),
                            Textarea::make('body')->required()->rows(8)->maxLength(8000),
                        ]),
                ])
                ->action(function (array $data, EntryReport $record) {
                    $record->update(['title' => $data['title'], 'summary' => $data['summary'] ?? '', 'sections' => array_values($data['sections']), 'edited' => true]);
                    foreach ($data['emails'] ?? [] as $e) {
                        $email = $record->emails()->where('status', 'waiting')->find($e['id'] ?? 0);
                        if ($email) {
                            $scores = app(Humaniser::class)->score($e['subject'], $e['body']);
                            $email->update(['subject' => $e['subject'], 'body' => $e['body'], 'spam_score' => $scores['spam'], 'ai_score' => $scores['ai'], 'notes' => mb_substr($scores['notes'], 0, 500) ?: null]);
                        }
                    }
                    Notification::make()->success()->title('Saved')->send();
                }),
            Action::make('again')->label('Write again')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->visible(fn (EntryReport $record) => $record->status !== 'writing')
                ->requiresConfirmation()->modalDescription('Asks the AI for a new report with the guide as it is now. It replaces this one and uses the AI again. With hold-for-approval on, they will not see it until you approve it.')
                ->action(function (EntryReport $record) {
                    WriteEntryReport::dispatch($record->id, true);
                    Notification::make()->success()->title('Writing a new report')->body('Refresh this page in a minute.')->send();
                }),
            Action::make('open')->label('Their page')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->url(fn (EntryReport $record) => $record->entry->url(), true),
        ];
    }
}
