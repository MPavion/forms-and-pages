<?php

namespace App\Filament\Resources\Entries\Pages;

use App\Filament\Resources\Entries\EntryResource;
use App\Models\Entry;
use Filament\Resources\Pages\ViewRecord;

class ViewEntry extends ViewRecord
{
    protected static string $resource = EntryResource::class;

    public function getTitle(): string
    {
        /** @var Entry $entry */
        $entry = $this->getRecord();

        return $entry->form->name.': '.$entry->statusLabel();
    }
}
