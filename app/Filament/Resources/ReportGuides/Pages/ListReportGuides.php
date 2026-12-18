<?php

namespace App\Filament\Resources\ReportGuides\Pages;

use App\Filament\Resources\ReportGuides\ReportGuideResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListReportGuides extends ListRecords
{
    protected static string $resource = ReportGuideResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
