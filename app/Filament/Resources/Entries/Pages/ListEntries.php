<?php

namespace App\Filament\Resources\Entries\Pages;

use App\Filament\Resources\Entries\EntryResource;
use App\Models\Form;
use App\Services\Forms\EntryExport;
use App\Support\CurrentWorkspace;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListEntries extends ListRecords
{
    protected static string $resource = EntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Download CSV')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->schema([
                    Select::make('form_id')->label('Form')->required()
                        ->options(fn () => Form::where('workspace_id', CurrentWorkspace::id())->orderBy('name')->pluck('name', 'id')),
                    Toggle::make('finished_only')->label('Only finished entries')->default(true),
                ])
                ->action(function (array $data) {
                    $form = Form::where('workspace_id', CurrentWorkspace::id())->findOrFail($data['form_id']);

                    return response()->streamDownload(fn () => EntryExport::write($form, (bool) $data['finished_only'], fopen('php://output', 'w')),
                        $form->slug.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
                }),
        ];
    }
}
