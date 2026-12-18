<?php

namespace App\Filament\Resources\EntryReports;

use App\Filament\Resources\EntryReports\Pages\ListEntryReports;
use App\Filament\Resources\EntryReports\Pages\ViewEntryReport;
use App\Models\EntryReport;
use App\Models\ReportGuide;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Every AI report written, with the ones waiting for Martin's approval first. */
class EntryReportResource extends Resource
{
    protected static ?string $model = EntryReport::class;

    protected static ?string $modelLabel = 'report';

    protected static ?string $navigationLabel = 'Reports';

    protected static string|UnitEnum|null $navigationGroup = 'AI reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?int $navigationSort = 6;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereHas('entry.form', fn (Builder $q) => $q->where('workspace_id', CurrentWorkspace::id()));
    }

    public static function getNavigationBadge(): ?string
    {
        $held = static::getEloquentQuery()->where('status', 'held')->count();

        return $held ? (string) $held : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(fn (EntryReport $record) => $record->statusLabel())->schema([
                Text::make(fn (EntryReport $record) => new HtmlString(self::reportHtml($record))),
            ]),
            Section::make('Follow-up emails')->visible(fn (EntryReport $record) => $record->emails()->exists())
                ->description('Sent a few days apart once they can see the report. Scores over 30 are worth a look before you approve.')
                ->schema([
                    Text::make(fn (EntryReport $record) => new HtmlString(self::emailsHtml($record))),
                ]),
            Section::make('How it was written')->collapsed()->schema([
                Text::make(fn (EntryReport $record) => new HtmlString(self::detailsHtml($record))),
            ]),
        ]);
    }

    public static function reportHtml(EntryReport $r): string
    {
        if (! $r->title) {
            return e($r->error ?: 'Not written yet.');
        }
        $html = ($r->error ? '<p style="color:#b45309">'.e($r->error).'</p>' : '')
            .'<h2 style="font-size:1.25rem;font-weight:700;margin:0 0 .4rem">'.e($r->title).'</h2>'
            .'<p style="margin:0 0 1rem;color:#4b5563">'.e($r->summary).'</p>';
        foreach ($r->sections ?? [] as $s) {
            $html .= '<h3 style="font-weight:700;margin:1rem 0 .3rem">'.e($s['heading']).'</h3><p>'.nl2br(e($s['body'])).'</p>';
        }

        return $html.'<p style="margin-top:1rem;font-size:.85rem;color:#6b7280">'.e($r->guide?->disclaimerText() ?? ReportGuide::DEFAULT_DISCLAIMER).'</p>';
    }

    public static function emailsHtml(EntryReport $r): string
    {
        return $r->emails->map(function ($e) {
            $due = $e->status === 'sent' ? 'sent '.$e->sent_at?->timezone('Europe/London')->format('j M Y H:i')
                : ($e->status === 'stopped' ? 'stopped (unsubscribed or no longer allowed)' : 'due '.($e->dueAt()?->timezone('Europe/London')->format('j M Y') ?? 'once approved'));
            $warn = $e->spam_score > 30 || $e->ai_score > 30 ? ' style="color:#b45309"' : '';

            return '<div style="margin-bottom:1rem"><div style="font-size:.85rem;color:#6b7280">Email '.$e->position.', '.e($due).' · '
                .'<span'.$warn.'>spam '.$e->spam_score.', sounds like AI '.$e->ai_score.($e->notes ? ' ('.e($e->notes).')' : '').'</span></div>'
                .'<div style="font-weight:700">'.e($e->subject).'</div><div>'.nl2br(e($e->body)).'</div></div>';
        })->implode('');
    }

    public static function detailsHtml(EntryReport $r): string
    {
        $rows = [
            'AI' => $r->provider ? config("reports.providers.{$r->provider}.label").', '.$r->model : 'not yet',
            'Tokens' => number_format($r->input_tokens).' in, '.number_format($r->output_tokens).' out',
            'Cost' => $r->costLabel().' (estimate)',
            'Written' => $r->written_at?->timezone('Europe/London')->format('j M Y H:i') ?? 'not yet',
            'Approved' => $r->approved_at?->timezone('Europe/London')->format('j M Y H:i') ?? 'no',
            'Emailed the link' => $r->emailed_at?->timezone('Europe/London')->format('j M Y H:i') ?? 'no',
            'Edited by hand' => $r->edited ? 'yes' : 'no',
            'Brain items used' => collect($r->inputs['brain'] ?? [])->map(fn ($b) => '#'.$b['id'].' '.$b['title'])->implode(', ') ?: 'none',
            'Tries' => (string) $r->attempts,
        ];

        return collect($rows)->map(fn ($v, $k) => '<div><strong>'.e($k).':</strong> '.e($v).'</div>')->implode('')
            .'<div style="margin-top:.5rem"><a style="text-decoration:underline" href="'.e(url('/admin/entries/'.$r->entry_id)).'">Open their answers</a></div>';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('entry.form'))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Report')->placeholder('Not written')->limit(60)
                    ->description(fn (EntryReport $r) => $r->entry?->email),
                TextColumn::make('entry.form.name')->label('Form')->badge(),
                TextColumn::make('status')->badge()->formatStateUsing(fn (EntryReport $r) => $r->statusLabel())->color(fn ($state) => EntryReport::COLOURS[$state] ?? 'gray'),
                TextColumn::make('provider')->label('AI')->formatStateUsing(fn ($state) => config("reports.providers.{$state}.label") ?? $state)->toggleable(),
                TextColumn::make('cost_micro_usd')->label('Cost')->formatStateUsing(fn (EntryReport $r) => $r->costLabel())->toggleable(),
                TextColumn::make('updated_at')->label('Changed')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(EntryReport::STATUSES),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListEntryReports::route('/'), 'view' => ViewEntryReport::route('/{record}')];
    }
}
