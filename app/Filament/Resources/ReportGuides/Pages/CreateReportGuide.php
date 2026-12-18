<?php

namespace App\Filament\Resources\ReportGuides\Pages;

use App\Filament\Resources\ReportGuides\ReportGuideResource;
use App\Support\CurrentWorkspace;
use Filament\Resources\Pages\CreateRecord;

class CreateReportGuide extends CreateRecord
{
    protected static string $resource = ReportGuideResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['workspace_id' => CurrentWorkspace::id()];
    }
}
