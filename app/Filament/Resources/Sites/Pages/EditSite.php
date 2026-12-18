<?php

namespace App\Filament\Resources\Sites\Pages;

use App\Filament\Resources\Sites\SiteResource;
use App\Services\Forms\SiteBranding;
use Filament\Resources\Pages\EditRecord;

class EditSite extends EditRecord
{
    protected static string $resource = SiteResource::class;

    /** A new or changed brain item is fetched straight away. */
    protected function afterSave(): void
    {
        if ($this->record->wasChanged('brain_item_id') && $this->record->brain_item_id) {
            app(SiteBranding::class)->refresh($this->record);
        }
    }
}
