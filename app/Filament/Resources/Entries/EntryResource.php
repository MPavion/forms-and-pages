<?php

namespace App\Filament\Resources\Entries;

use App\Filament\Resources\Entries\Pages\ListEntries;
use App\Filament\Resources\Entries\Pages\ViewEntry;
use App\Models\Entry;
use App\Models\Site;
use App\Services\Forms\EntryRetention;
use App\Services\Forms\FormDesk;
use App\Services\Forms\FormSchema;
use App\Services\Forms\FormScoring;
use App\Support\CurrentWorkspace;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** Everyone who opened a form: finished, part way, or stopped. */
class EntryResource extends Resource
{
    protected static ?string $model = Entry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('site', 'form.site')->whereHas('form', fn (Builder $query) => $query->where('workspace_id', CurrentWorkspace::id()));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Answers')->schema([
                Text::make(fn (Entry $record) => new HtmlString(self::answersHtml($record))),
            ]),
            Section::make('How long it is kept')->visible(fn (Entry $record) => $record->form->private_answers)->schema([
                Text::make(fn (Entry $record) => self::keptText($record)),
            ]),
            Section::make('Documents')->schema([
                Text::make(fn (Entry $record) => new HtmlString(self::filesHtml($record))),
            ]),
            Section::make('Where they came from')->collapsed()->schema([
                Text::make(fn (Entry $record) => new HtmlString(collect($record->meta ?? [])->map(fn ($v, $k) => '<div><strong>'.e($k).':</strong> '.e(is_scalar($v) ? (string) $v : json_encode($v)).'</div>')->implode('') ?: 'Nothing recorded.')),
            ]),
        ]);
    }

    /** When a private entry will be deleted, and why not if it is on hold. */
    public static function keptText(Entry $entry): string
    {
        $due = app(EntryRetention::class)->dueOn($entry);
        $from = $entry->last_session_on ? 'Last session: '.$entry->last_session_on->format('j F Y').'.' : 'No last session date is recorded.';
        if ($entry->hold_reason) {
            return $from.' On hold, so it will not be deleted. Reason: '.$entry->hold_reason.'. Look at it again on '.$entry->hold_until?->format('j F Y').'.';
        }

        return $from.' '.($due ? 'Due to be deleted from '.$due->format('j F Y').', after '.EntryRetention::NOTICE_DAYS.' days\' notice.' : 'No deletion period is set on the form.');
    }

    public static function answersHtml(Entry $entry): string
    {
        $desk = app(FormDesk::class);
        $html = '';
        foreach ($entry->steps() as $step) {
            $html .= '<div style="margin-bottom:.8rem"><strong>'.e($step['title']).'</strong><dl style="margin:.3rem 0 0">';
            foreach ($step['fields'] as $f) {
                if ($f['type'] === 'signature' && FormSchema::validSignature($entry->answers[$f['key']] ?? null)) {
                    $html .= '<dt style="color:#6b7280;font-size:.85rem">'.e($f['label']).'</dt><dd style="margin:0 0 .4rem"><img alt="Signature" style="max-width:320px;border:1px solid #e5e7eb;background:#fff" src="'
                        .e($entry->answers[$f['key']]).'"></dd>';
                } elseif (! FormSchema::isDisplay($f)) {
                    $html .= '<dt style="color:#6b7280;font-size:.85rem">'.e($f['label']).'</dt><dd style="margin:0 0 .4rem">'.e($desk->display($f, $entry->answers[$f['key']] ?? null, $entry)).'</dd>';
                }
            }
            $html .= '</dl></div>';
        }
        if ($entry->hasResults()) {
            $html .= '<div style="margin-bottom:.8rem"><strong>Results</strong><ul style="margin:.3rem 0 0 1.2rem;list-style:disc">'
                .collect($entry->scores['results'])->map(fn ($r) => '<li>'.e(isset($r['score']) ? ($r['label'] ?? 'Score').': '.FormScoring::show($r['score']).' out of '.FormScoring::show($r['max']).' ('.$r['title'].')' : $r['title']).'</li>')->implode('')
                .'</ul></div>';
        }
        if ($entry->consentText()) {
            $html .= '<p style="color:#6b7280;font-size:.85rem">Agreement ticked: "'.e($entry->meta['consent_text'] ?? '').'"</p>';
        }

        return $html ?: 'No answers yet.';
    }

    public static function filesHtml(Entry $entry): string
    {
        $files = $entry->files()->orderBy('id')->get();
        if ($files->isEmpty()) {
            return 'None.';
        }

        return $files->map(fn ($f) => $f->deleted_at ? e($f->name).' <span style="color:#888">(deleted '.$f->deleted_at->format('j M Y').')</span>'
            : '<a style="text-decoration:underline" href="'.e(route('admin.files.file', $f)).'">'.e($f->name).'</a>')->implode('<br>')
            .'<br><br><a style="text-decoration:underline" href="'.e(route('admin.files.pack', $entry)).'">Download answers and documents (zip)</a>';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('form', 'version'))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('who')->label('Who')
                    ->state(fn (Entry $r) => $r->answers['company'] ?? $r->answers['company_name_manual'] ?? trim(($r->answers['first_name'] ?? '').' '.($r->answers['last_name'] ?? '')) ?: ($r->email ?: 'Not given yet'))
                    ->description(fn (Entry $r) => $r->email),
                TextColumn::make('form.name')->label('Form')->badge(),
                TextColumn::make('website')->label('Website')->state(fn (Entry $r) => $r->site?->name ?? $r->form?->site?->name)->toggleable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state, Entry $r) => $r->statusLabel())->color(fn ($state) => Entry::COLOURS[$state] ?? 'gray')
                    ->description(fn (Entry $r) => $r->abandoned_at && ! $r->isDone() ? 'Stopped, '.$r->reminders_sent.' reminder'.($r->reminders_sent === 1 ? '' : 's').' sent' : null),
                TextColumn::make('updated_at')->label('Last activity')->since()->sortable(),
                TextColumn::make('meta.utm_source')->label('Source')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('form_id')->label('Form')->relationship('form', 'name', fn (Builder $query) => $query->where('workspace_id', CurrentWorkspace::id())),
                SelectFilter::make('site_id')->label('Website')
                    ->options(fn () => Site::where('workspace_id', CurrentWorkspace::id())->orderBy('name')->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->where(fn (Builder $q) => $q->where('site_id', $data['value'])
                            ->orWhere(fn (Builder $q) => $q->whereNull('site_id')->whereHas('form', fn (Builder $f) => $f->where('site_id', $data['value']))))
                        : $query),
                SelectFilter::make('status')->options(Entry::STATUSES),
                TernaryFilter::make('abandoned')->label('Stopped part way')
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('abandoned_at')->whereNotIn('status', ['completed', 'awaiting_documents']),
                        false: fn (Builder $query) => $query->whereNull('abandoned_at')),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListEntries::route('/'), 'view' => ViewEntry::route('/{record}')];
    }
}
