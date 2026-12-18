<?php

namespace App\Filament\Resources\Forms\Pages;

use App\Filament\Resources\Forms\FormResource;
use App\Models\Form;
use App\Models\Site;
use App\Support\CurrentWorkspace;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListForms extends ListRecords
{
    protected static string $resource = FormResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New form')];
    }

    /** A button per website across the top (Martin, 2026-12-18): one click shows every form on that website. */
    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('All websites')];
        foreach (Site::where('workspace_id', CurrentWorkspace::id())->orderBy('name')->get() as $site) {
            $tabs['site-'.$site->id] = Tab::make($site->name)
                ->badge(fn () => Form::where('workspace_id', $site->workspace_id)->onSite($site->id)->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->onSite($site->id));
        }

        return $tabs;
    }
}
