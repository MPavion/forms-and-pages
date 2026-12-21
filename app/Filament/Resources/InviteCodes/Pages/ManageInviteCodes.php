<?php

namespace App\Filament\Resources\InviteCodes\Pages;

use App\Filament\Resources\InviteCodes\InviteCodeResource;
use App\Models\InviteCode;
use App\Support\CurrentWorkspace;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageInviteCodes extends ManageRecords
{
    protected static string $resource = InviteCodeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New code')
                ->using(function (array $data): InviteCode {
                    $code = InviteCode::make(CurrentWorkspace::id(), $data['label'], $data['code'] ?? null,
                        filled($data['max_uses'] ?? null) ? (int) $data['max_uses'] : null, $data['form_id'] ?? null, $data['expires_at'] ?? null);
                    $code->update(['active' => (bool) ($data['active'] ?? true)]);

                    return $code;
                }),
        ];
    }
}
