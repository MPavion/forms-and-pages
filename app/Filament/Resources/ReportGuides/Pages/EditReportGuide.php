<?php

namespace App\Filament\Resources\ReportGuides\Pages;

use App\Filament\Resources\ReportGuides\ReportGuideResource;
use App\Models\Entry;
use App\Models\ReportGuide;
use App\Services\Reports\BrainClient;
use App\Services\Reports\ReportDesk;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Throwable;

class EditReportGuide extends EditRecord
{
    protected static string $resource = ReportGuideResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')->label('Test on an entry')->icon(Heroicon::OutlinedBeaker)
                ->modalDescription('Saves the guide, then writes a report for a finished entry and shows it to you. Nothing is saved on the entry and nobody is emailed. It does use the AI, so it counts towards the monthly limit.')
                ->schema([
                    Select::make('entry_id')->label('Finished entry')->required()->searchable()
                        ->options(fn (ReportGuide $record) => Entry::where('form_id', $record->form_id)->whereIn('status', ['completed', 'awaiting_documents'])
                            ->latest('completed_at')->limit(50)->get()
                            ->mapWithKeys(fn (Entry $e) => [$e->id => '#'.$e->id.', '.($e->completed_at?->timezone('Europe/London')->format('j M Y H:i') ?? '').($e->email ? ', '.$e->email : '')])),
                ])
                ->action(function (array $data, ReportGuide $record) {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    $record->refresh();
                    $entry = Entry::where('form_id', $record->form_id)->findOrFail($data['entry_id']);
                    $desk = app(ReportDesk::class);
                    if ($why = $desk->tooThin($entry, $record)) {
                        Notification::make()->warning()->title('No report would be made')->body($why)->persistent()->send();

                        return;
                    }
                    try {
                        $r = $desk->compose($entry, $record);
                    } catch (Throwable $e) {
                        Notification::make()->danger()->title('The test report could not be written')->body($e->getMessage())->persistent()->send();

                        return;
                    }
                    $html = '<p><strong>'.e($r['title']).'</strong></p><p>'.e($r['summary']).'</p>'
                        .collect($r['sections'])->map(fn ($s) => '<p><strong>'.e($s['heading']).'</strong><br>'.nl2br(e($s['body'])).'</p>')->implode('')
                        .'<p style="color:#888">'.e(config("reports.providers.{$r['provider']}.label").', '.$r['model'].', '.number_format($r['input_tokens'] + $r['output_tokens']).' tokens').'</p>';
                    Notification::make()->success()->title('Test report')->body(new HtmlString($html))->persistent()->send();
                }),
            Action::make('brain')->label('Check brain items')->icon(Heroicon::OutlinedBookOpen)->color('gray')
                ->visible(fn (ReportGuide $record) => ! empty($record->brain_items))
                ->action(function (ReportGuide $record) {
                    try {
                        $items = app(BrainClient::class)->items($record->brain_items);
                        $list = collect($items)->map(fn ($c, $id) => '#'.$id.' '.$c['title'].' ('.number_format(mb_strlen($c['text'])).' characters)')->implode("\n");
                        Notification::make()->success()->title('The brain items can be read')->body(new HtmlString(nl2br(e($list))))->persistent()->send();
                    } catch (Throwable $e) {
                        Notification::make()->danger()->title('The brain items could not be read')->body($e->getMessage())->persistent()->send();
                    }
                }),
        ];
    }
}
