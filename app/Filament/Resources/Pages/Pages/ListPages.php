<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use App\Models\Site;
use App\Support\CurrentWorkspace;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPages extends ListRecords
{
    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New page')];
    }

    /** A button per website across the top, as on the forms list. */
    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('All websites')];
        foreach (Site::where('workspace_id', CurrentWorkspace::id())->orderBy('name')->get() as $site) {
            $tabs['site-'.$site->id] = Tab::make($site->name)->badge(fn () => $site->pages()->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('site_id', $site->id));
        }

        return $tabs;
    }
}
