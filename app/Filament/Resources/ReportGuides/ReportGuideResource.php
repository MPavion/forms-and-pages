<?php

namespace App\Filament\Resources\ReportGuides;

use App\Filament\Resources\ReportGuides\Pages\CreateReportGuide;
use App\Filament\Resources\ReportGuides\Pages\EditReportGuide;
use App\Filament\Resources\ReportGuides\Pages\ListReportGuides;
use App\Models\Form;
use App\Models\ReportGuide;
use App\Support\CurrentWorkspace;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * One report guide per form: how the AI should write each person's report. Kept apart from the form editor on purpose,
 * so the guide can change without touching the questions people answer.
 */
class ReportGuideResource extends Resource
{
    protected static ?string $model = ReportGuide::class;

    protected static ?string $modelLabel = 'report guide';

    protected static ?string $navigationLabel = 'Report guides';

    protected static string|UnitEnum|null $navigationGroup = 'AI reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?int $navigationSort = 5;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('workspace_id', CurrentWorkspace::id());
    }

    public static function form(Schema $schema): Schema
    {
        $providers = ReportGuide::providers();

        return $schema->columns(1)->components([
            Section::make('Form')->columns(2)->schema([
                Select::make('form_id')->label('Form')->required()->searchable()
                    ->options(fn (?ReportGuide $record) => Form::where('workspace_id', CurrentWorkspace::id())
                        ->where(fn (Builder $q) => $q->whereDoesntHave('reportGuide')->when($record, fn ($q) => $q->orWhere('id', $record->form_id)))
                        ->orderBy('name')->pluck('name', 'id'))
                    ->disabled(fn (?ReportGuide $record) => (bool) $record?->exists)->dehydrated(fn (?ReportGuide $record) => ! $record?->exists),
                Toggle::make('active')->label('Write a report for everyone who finishes it')->inline(false),
            ]),
            Section::make('Guide')->description('What the report is for, how to read the answers and results, what to say for each kind of result, its sections, tone and length, and anything it must never say. Write it as you would brief a colleague.')
                ->schema([
                    Textarea::make('guide')->label('')->rows(18)->maxLength(60000)
                        ->requiredIf('active', true)->validationMessages(['required_if' => 'Write the guide before switching reports on.']),
                    TagsInput::make('brain_items')->label('Marking criteria from the brain')->placeholder('Brain item number, e.g. 2801')
                        ->helperText('The numbers of brain items that hold the marking criteria. Their full text is read each time (kept for ten minutes) and given to the AI with the guide.')
                        ->nestedRecursiveRules(['regex:/^#?\d{1,9}$/']),
                    Textarea::make('disclaimer')->label('Disclaimer under every report')->rows(3)->maxLength(2000)
                        ->placeholder(ReportGuide::DEFAULT_DISCLAIMER)->helperText('Shown word for word. Leave empty for the wording shown here.'),
                ]),
            Section::make('Which AI')->columns(3)->schema([
                Select::make('provider')->label('AI')->options($providers)->placeholder('Default under Settings'),
                TextInput::make('model')->label('Model')->maxLength(80)
                    ->placeholder(fn ($get) => config('reports.providers.'.($get('provider') ?: 'anthropic').'.model'))
                    ->helperText('Leave empty for the usual model.'),
                Select::make('backup_provider')->label('If it fails, try')->options($providers)->placeholder('No backup'),
            ]),
            Section::make('Checks')->columns(2)->schema([
                Toggle::make('hold_for_review')->label('Hold each report for my approval')->inline(false)
                    ->helperText('They see nothing until you press Approve under Reports.'),
                TextInput::make('min_answers')->label('Fewest answered questions for a report')->numeric()->minValue(1)->maxValue(200)->required()
                    ->helperText('Below this, no report is made (no thin reports). Contact details do not count.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('form')->withCount(['reports', 'reports as held_count' => fn (Builder $q) => $q->where('status', 'held')]))
            ->columns([
                TextColumn::make('form.name')->label('Form')->searchable(),
                IconColumn::make('active')->label('On')->boolean(),
                TextColumn::make('provider')->label('AI')->formatStateUsing(fn (ReportGuide $r) => ReportGuide::providers()[$r->mainProvider()])
                    ->state(fn (ReportGuide $r) => $r->mainProvider()),
                TextColumn::make('reports_count')->label('Reports'),
                TextColumn::make('held_count')->label('Waiting for you'),
                TextColumn::make('updated_at')->label('Changed')->since(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListReportGuides::route('/'), 'create' => CreateReportGuide::route('/create'), 'edit' => EditReportGuide::route('/{record}/edit')];
    }
}
