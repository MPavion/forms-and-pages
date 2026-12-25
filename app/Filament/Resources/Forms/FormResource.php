<?php

namespace App\Filament\Resources\Forms;

use App\Filament\Resources\Forms\Pages\BuildForm;
use App\Filament\Resources\Forms\Pages\CreateForm;
use App\Filament\Resources\Forms\Pages\EditForm;
use App\Filament\Resources\Forms\Pages\ListForms;
use App\Jobs\SendEntryToSheet;
use App\Models\EntryDeletion;
use App\Models\Form;
use App\Models\Site;
use App\Services\Forms\EntryRetention;
use App\Services\Forms\FormSchema;
use App\Services\Forms\FormScoring;
use App\Support\CurrentWorkspace;
use App\Support\Turnstile;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Forms. Questions are edited in the drag-and-drop builder (Pages\BuildForm) or as data in the code view, which
 * Claude uses; both edit the same draft. Changes are a draft until "Publish", so a live website never shows a half-made form.
 * Every form belongs to a website (Martin, 2026-12-18).
 */
class FormResource extends Resource
{
    protected static ?string $model = Form::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('workspace_id', CurrentWorkspace::id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Form')->columns(2)->schema([
                TextInput::make('name')->label('Name (only you see this)')->required()->maxLength(120),
                Select::make('site_id')->label('Website')->relationship('site', 'name', fn (Builder $query) => $query->where('workspace_id', CurrentWorkspace::id()))
                    ->required()->helperText('The main website for this form. Private links made by Martin\'s Leads use it.'),
                Select::make('sites')->label('Also on these websites')->multiple()->preload()
                    ->relationship('sites', 'name', fn (Builder $query) => $query->where('sites.workspace_id', CurrentWorkspace::id()))
                    ->helperText('Each website shows the form in its own look, and emails to people go out in the name of the website they used.'),
                TextInput::make('slug')->label('Web address')->prefix('/f/')->required()->maxLength(80)
                    ->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')->unique(ignoreRecord: true)
                    ->helperText('Lower case letters, numbers and dashes. Changing it breaks links already sent and embeds already pasted.'),
                Select::make('category')->label('Type of form')->options(Form::CATEGORIES)->default('other')->required()->selectablePlaceholder(false)
                    ->helperText('Used to filter the forms list.'),
                Toggle::make('active')->label('Form is live')->inline(false),
                Toggle::make('captcha')->label('Spam check')->inline(false)->default(true)
                    ->helperText(fn () => Turnstile::ready() ? 'Cloudflare Turnstile, usually invisible.' : 'Needs the Turnstile keys under Settings first.'),
                Toggle::make('remember_me')->label('Offer "Remember me"')->inline(false)
                    ->helperText('A tick box under the email. Next time, on any form of this kind on the same website, their name and email are filled in and hidden, with "Welcome back" and a "Not you?" link. Needs an Email question.'),
                Toggle::make('save_later')->label('Offer "Save and finish later"')->inline(false)
                    ->helperText('A link beside the buttons that emails people their private link, so they can carry on another time. Good for long forms. Not used on order and booking forms.'),
                TextInput::make('headline')->required()->maxLength(120)->columnSpanFull(),
                Textarea::make('intro')->rows(2)->maxLength(300)->columnSpanFull(),
                Textarea::make('thank_you')->label('Thank-you message (shown and emailed)')->rows(2)->maxLength(500)->columnSpanFull(),
                TextInput::make('button_texts.submit')->label('Submit button')->placeholder('Submit')->maxLength(40),
                TextInput::make('button_texts.next')->label('Next button')->placeholder('Next')->maxLength(40),
                TextInput::make('button_texts.back')->label('Back button')->placeholder('Back')->maxLength(40),
            ]),
            Section::make('Look')->description('Logo and colour are used only where the website has none (set under Sites).')->columns(3)->collapsed()->schema([
                Select::make('look')->label('Style')->options(Form::LOOKS)->default('site')->selectablePlaceholder(false),
                ColorPicker::make('brand_colour')->label('Brand colour')->regex('/^#[0-9a-fA-F]{6}$/'),
                TextInput::make('logo_url')->label('Logo web address')->url()->maxLength(250),
            ]),
            Section::make('Privacy')->description('Leave blank to use the website\'s details.')->columns(3)->collapsed()->schema([
                TextInput::make('controller_name')->label('Responsible for the data')->maxLength(200),
                TextInput::make('controller_details')->label('Company number and address')->maxLength(250),
                TextInput::make('privacy_email')->label('Privacy contact email')->email()->maxLength(200),
            ]),
            Section::make('Private answers')->description('For health and other sensitive answers. They are encrypted, and only an admin signed in here can read them.')->columns(2)->collapsible()
                ->collapsed(fn (?Form $record) => ! $record?->private_answers)->schema([
                    Toggle::make('private_answers')->label('Private form')->inline(false)->live()
                        ->disabled(fn (?Form $record) => (bool) $record?->private_answers && $record->entries()->exists())
                        ->helperText('Its answers never go to an AI, a webhook, a Google Sheet, Notifuse or Martin\'s Leads, and "Remember me" is off. Emails about new entries carry a link only. It can\'t be switched off once the form has entries. Uploaded documents are not encrypted, so avoid asking for them.'),
                    TextInput::make('delete_entries_after_months')->label('Delete entries after (months)')->numeric()->integer()->minValue(1)->maxValue(120)
                        ->visible(fn (Get $get) => (bool) $get('private_answers'))->required()
                        ->helperText('Counted from the last session date set on the entry, or from when it was finished. You get '.EntryRetention::NOTICE_DAYS.' days\' notice and can put an entry on hold.'),
                    Text::make(fn (?Form $record) => new HtmlString(self::deletions($record)))->columnSpanFull(),
                ]),
            Section::make('Show on a website')->collapsible()->schema([
                Text::make(fn (?Form $record) => new HtmlString($record?->exists ? self::whereToShow($record) : 'Save the form first.')),
                Textarea::make('embed_sites')->label('Other web addresses that may show it')->rows(2)
                    ->helperText('On top of the websites\' own addresses. One per line; secure (https) sites only.')
                    ->rule(fn () => function ($attr, $value, $fail) {
                        foreach (preg_split('/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $site) {
                            if (! Form::origin($site)) {
                                $fail('"'.$site.'" is not a secure (https) web address.');
                            }
                        }
                    }),
            ]),
            Section::make('When it is finished')->collapsible()->collapsed()
                ->description('Where people go next, who is told, and a Google Sheet with a row per entry.')->columns(2)->schema([
                    TextInput::make('redirect_url')->label('Go to this page when finished')->url()->maxLength(250)->columnSpanFull()
                        ->rule(fn () => function ($attr, $value, $fail) {
                            if (filled($value) && ! str_starts_with(strtolower((string) $value), 'https://')) {
                                $fail('Use a secure (https) address.');
                            }
                        })
                        ->helperText('Leave blank to show the thank-you message. Not used when the form shows quiz results, or when documents are still to come. An embed\'s own data-redirect wins.'),
                    TextInput::make('notify_emails')->label('Email each new entry to')->maxLength(500)->columnSpanFull()->placeholder('you@example.com, colleague@example.com')
                        ->rule(fn () => function ($attr, $value, $fail) {
                            foreach (preg_split('/[\\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $e) {
                                if (! filter_var($e, FILTER_VALIDATE_EMAIL)) {
                                    $fail("\"{$e}\" is not an email address.");
                                }
                            }
                        })
                        ->helperText('Up to 5 addresses, separated by commas. Each email has the answers and a link to the entry; replying goes to the person who filled it in. For a private form, the link only.'),
                    TextInput::make('sheet_url')->label('Google Sheet (Apps Script link)')->maxLength(250)->columnSpanFull()
                        ->placeholder('https://script.google.com/macros/s/…/exec')
                        ->regex(SendEntryToSheet::URL_PATTERN)->validationMessages(['regex' => 'Paste the web app link from Apps Script: https://script.google.com/macros/s/…/exec'])
                        ->helperText(new HtmlString('Adds a row per finished entry, with a column per question. To set it up: open the Google Sheet, Extensions &gt; Apps Script, replace the code with the lines below, then Deploy &gt; New deployment &gt; Web app, "Execute as: Me", "Who has access: Anyone", and paste the web app link here.'
                            .'<pre style="white-space:pre-wrap;font-size:12px;user-select:all;margin-top:6px">'.e("function doPost(e) {\n  var d = JSON.parse(e.postData.contents), s = SpreadsheetApp.getActiveSpreadsheet().getSheets()[0];\n  var h = s.getLastColumn() ? s.getRange(1, 1, 1, s.getLastColumn()).getValues()[0] : [];\n  Object.keys(d).forEach(function (k) { if (h.indexOf(k) < 0) { h.push(k); s.getRange(1, h.length).setValue(k); } });\n  s.appendRow(h.map(function (k) { return d[k] === undefined ? '' : d[k]; }));\n  return ContentService.createTextOutput('ok');\n}").'</pre>')),
                ]),
            Section::make('Send entries on (webhook)')->collapsible()->collapsed()
                ->description('Tells another system, such as Martin\'s Leads or n8n, each time someone finishes the form.')->columns(2)->schema([
                    TextInput::make('webhook_url')->label('Address')->url()->maxLength(500)->columnSpanFull()
                        ->rule(fn () => function ($attr, $value, $fail) {
                            if (filled($value) && ! str_starts_with(strtolower((string) $value), 'https://')) {
                                $fail('Use a secure (https) address.');
                            }
                        })
                        ->helperText('Gets the answers as JSON, signed with the secret below (X-Forms-Signature: sha256=HMAC of the body).'),
                    Toggle::make('webhook_on_abandon')->label('Also when someone stops part way (after their email is in)'),
                    Text::make(fn (?Form $record) => new HtmlString($record?->exists ? 'Signing secret: <code style="user-select:all">'.e($record->signingSecret()).'</code>' : '')),
                ]),
            Section::make('Reminders and files')->columns(4)
                ->description('Reminders go only to people who typed an email address and stopped, between 8am and 8pm UK time, each with a link to stop them.')
                ->schema([
                    TextInput::make('first_reminder_after_hours')->label('First reminder after (hours)')->numeric()->minValue(1)->maxValue(72)->required(),
                    TextInput::make('reminder_every_days')->label('Then every (days)')->numeric()->minValue(1)->maxValue(30)->required(),
                    TextInput::make('max_reminders')->label('Most reminders')->numeric()->minValue(0)->maxValue(5)->required(),
                    TextInput::make('delete_files_after_days')->label('Delete uploads after (days)')->numeric()->minValue(1)->maxValue(730)->required(),
                ]),
            Section::make('Questions')->description(fn (?Form $record) => $record?->hasUnpublishedChanges()
                    ? 'You have changes that are not live yet. Press Publish at the top when they are ready.'
                    : 'This is what people see now.')
                ->headerActions([Action::make('build')->label('Open the builder')->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (?Form $record) => $record ? self::getUrl('build', ['record' => $record]) : null)])
                ->schema([Text::make(fn (?Form $record) => new HtmlString(self::preview($record?->steps ?? [])))]),
            Section::make('Code view (for Claude)')->description('The same questions as data: steps, each with fields. Claude writes and fixes forms here; the builder edits the same thing. Checked when saved.')
                ->collapsed()->schema([
                    Textarea::make('steps')->label('')->rows(18)->required()
                        ->formatStateUsing(fn ($state) => json_encode(is_string($state) ? json_decode($state, true) : ($state ?? []), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
                        ->dehydrateStateUsing(fn ($state) => FormSchema::clean(json_decode((string) $state, true)))
                        ->rule(fn () => function ($attr, $value, $fail) {
                            $steps = json_decode((string) $value, true);
                            if (! is_array($steps) || FormSchema::clean($steps) === []) {
                                $fail('This is not a valid form. Each step needs a title and fields with key, type and label.');
                            }
                        }),
                ]),
            Section::make('Scoring and results (quizzes and self-assessments)')
                ->description('Optional. Points per answer are set on the options; this sets the score bands and the result each one gives. Leave empty for an ordinary form.')
                ->collapsed()->schema([
                    Text::make(fn (?Form $record) => new HtmlString(self::scoringPreview($record?->scoring))),
                    Textarea::make('scoring')->label('')->rows(12)
                        ->formatStateUsing(fn ($state) => $state ? json_encode(is_string($state) ? json_decode($state, true) : $state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '')
                        ->dehydrateStateUsing(fn ($state) => FormScoring::clean((string) $state))
                        ->rule(fn () => function ($attr, $value, $fail) {
                            if (filled($value) && FormScoring::clean((string) $value) === null) {
                                $fail('These scoring settings are not valid. Each result needs a min, a max and a title.');
                            }
                        }),
                ]),
        ]);
    }

    /** The latest deletions of this form's entries. */
    public static function deletions(?Form $form): string
    {
        $rows = $form?->exists ? EntryDeletion::where('form_id', $form->id)->latest('id')->limit(20)->get() : collect();

        return $rows->isEmpty() ? '' : '<strong>Latest deletions</strong><ul style="margin:.3rem 0 0 1.2rem;list-style:disc">'.$rows->map(fn (EntryDeletion $d) => '<li>'
            .e('Entry '.$d->entry_id.', '.$d->created_at->timezone('Europe/London')->format('j M Y').', '.($d->ok ? 'deleted '.(EntryDeletion::REASONS[$d->reason] ?? $d->reason) : 'could not be deleted')).'</li>')->implode('').'</ul>';
    }

    /** A readable list of the score bands. */
    public static function scoringPreview(?array $scoring): string
    {
        if (! $scoring) {
            return 'Not scored.';
        }
        $labels = collect($scoring['totals'] ?? [])->pluck('label', 'key');

        return '<ul style="margin:0 0 .5rem 1.2rem;list-style:disc">'.collect($scoring['results'])->map(fn ($r) => '<li>'.e(self::resultRule($r, $labels->all()).': '.$r['title']).'</li>')->implode('')
            .'</ul><span style="color:#888">'.(! empty($scoring['email']) ? 'Results are emailed with a private link.' : 'Results are shown on screen only.').'</span>';
    }

    public static function resultRule(array $r, array $labels): string
    {
        $range = fn ($c) => ($labels[$c['total']] ?? $c['total']).(isset($c['min'], $c['max']) ? ' '.FormScoring::show($c['min']).' to '.FormScoring::show($c['max'])
            : (isset($c['min']) ? ' at least '.FormScoring::show($c['min']) : ' at most '.FormScoring::show($c['max'])));
        $parts = array_merge(isset($r['total']) ? [$range($r)] : [], array_map($range, $r['when'] ?? []),
            isset($r['highest']) ? ['highest score is '.($labels[$r['highest']] ?? $r['highest'])] : []);

        return ($parts ? implode(' and ', $parts) : 'always').' ['.($r['section'] ?? '').']';
    }

    /** A readable list of the questions. */
    /** The embed code (the same on every website) and the form's own link for each of its websites. */
    public static function whereToShow(Form $form): string
    {
        $links = $form->allSites()->map(fn (Site $site) => '<li><strong>'.e($site->name).'</strong>'.($site->id === $form->site_id ? ' (main)' : '')
            .': <code style="user-select:all;word-break:break-all">'.e($form->publicUrl($site)).'</code></li>')->implode('');

        return '<strong>Embed on any of its websites</strong> (WordPress, Astro or any page). Paste this where the form should appear:<br>'
            .'<code style="user-select:all;word-break:break-all">'.e($form->embedSnippet()).'</code>'
            .'<br><span style="color:#888">It works out which website it is on and uses that website\'s look. In Astro, add is:inline: '
            .'<code style="user-select:all;word-break:break-all">'.e(str_replace(' async>', ' async is:inline>', $form->embedSnippet())).'</code>. '
            .'Add data-redirect="https://…" to go to a thank-you page when it is finished. '
            .'To match the page, set any of these in the site\'s CSS: <code>.fap-form { --fap-colour: #4f46e5; --fap-font: Inter, sans-serif; --fap-radius: 8px; --fap-background: transparent; --fap-text: #1f2933; }</code></span>'
            .'<br><br><strong>Or link to its own page on Forms and Pages</strong>, one per website, each in that website\'s look:<ul style="margin:4px 0 0 18px;list-style:disc">'.$links.'</ul>';
    }

    public static function preview(array $steps): string
    {
        $html = '';
        foreach ($steps as $i => $step) {
            $html .= '<div style="margin-bottom:.8rem"><strong>Step '.($i + 1).': '.e($step['title']).'</strong><ul style="margin:.3rem 0 0 1.2rem;list-style:disc">';
            foreach ($step['fields'] as $f) {
                $bits = [FormSchema::TYPES[$f['type']] ?? $f['type']];
                if (! empty($f['required'])) {
                    $bits[] = 'required';
                }
                if (isset($f['prefill'])) {
                    $bits[] = 'filled in when known';
                }
                if (isset($f['visible_if'])) {
                    $bits[] = 'only if '.self::conditionText($f['visible_if']);
                }
                if (isset($f['min'], $f['max'])) {
                    $bits[] = $f['min'].' to '.$f['max'].(! empty($f['scored']) ? ', counts as points' : '');
                }
                if (isset($f['score_group'])) {
                    $bits[] = 'points to '.$f['score_group'];
                }
                $options = isset($f['options']) ? ': '.collect($f['options'])->map(fn ($o) => $o['label']
                    .(isset($o['score']) ? ' ['.FormScoring::show($o['score']).']' : '')
                    .(isset($o['scores']) ? ' ['.collect($o['scores'])->map(fn ($n, $g) => $g.' '.FormScoring::show($n))->implode(', ').']' : ''))->implode(', ') : '';
                if (isset($f['rows'])) {
                    $options = ' rows: '.collect($f['rows'])->pluck('label')->implode(', ').'; choices'.$options;
                }
                $html .= '<li>'.e($f['label']).' <span style="color:#888">('.e(implode(', ', $bits)).')</span>'.e($options).'</li>';
            }
            $html .= '</ul></div>';
        }

        return $html ?: 'No questions yet.';
    }

    public static function conditionText(array $c): string
    {
        foreach (['all' => ' and ', 'any' => ' or '] as $join => $glue) {
            if (isset($c[$join])) {
                return implode($glue, array_map(fn ($x) => self::conditionText($x), $c[$join]));
            }
        }
        $ops = ['equals' => ' is ', 'not_equals' => ' is not ', 'contains' => ' includes ', 'at_least' => ' is at least ', 'at_most' => ' is at most '];
        foreach ($ops as $op => $words) {
            if (isset($c[$op])) {
                return $c['field'].$words.$c[$op];
            }
        }

        return '';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('site', 'publishedVersion')->withCount([
                'entries', 'entries as started_count' => fn (Builder $query) => $query->whereNotIn('status', ['sent', 'opened']),
                'entries as done_count' => fn (Builder $query) => $query->whereIn('status', ['completed', 'awaiting_documents']),
                'entries as abandoned_count' => fn (Builder $query) => $query->whereNotNull('abandoned_at')->whereNotIn('status', ['completed', 'awaiting_documents']),
            ]))
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('category')->label('Type of form')->options(Form::CATEGORIES)->multiple(),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)->filtersFormColumns(3)
            ->recordUrl(fn (Form $r) => self::getUrl('build', ['record' => $r]))
            ->columns([
                TextColumn::make('name')->searchable()->description(fn (Form $r) => '/f/'.$r->slug),
                TextColumn::make('made_by_ai')->label('Made by')->formatStateUsing(fn (?string $state) => $state ? 'Made by AI ('.$state.')' : null)
                    ->badge()->color('info')->placeholder('')->toggleable(),
                TextColumn::make('site.name')->label('Website')->badge(),
                TextColumn::make('category')->label('Type')->formatStateUsing(fn (?string $state) => Str::before(Form::CATEGORIES[$state] ?? 'Other', ' ('))
                    ->color('gray')->badge()->toggleable(),
                TextColumn::make('entries_count')->label('Opened')->tooltip('Times the form was shown, including on pages it is embedded in.'),
                TextColumn::make('started_count')->label('Started')->tooltip('Answered at least one question.'),
                TextColumn::make('done_count')->label('Completed'),
                TextColumn::make('abandoned_count')->label('Stopped part way'),
                TextColumn::make('state')->label('')->badge()
                    ->state(fn (Form $r) => ! $r->active ? 'Off' : (! $r->isPublished() ? 'Not published' : ($r->hasUnpublishedChanges() ? 'Live, changes waiting' : 'Live')))
                    ->color(fn ($state) => match ($state) {
                        'Live' => 'success', 'Off' => 'gray', default => 'warning'
                    }),
            ])
            ->recordActions([
                Action::make('build')->label('Build')->icon(Heroicon::OutlinedPencilSquare)->url(fn (Form $r) => self::getUrl('build', ['record' => $r])),
                Action::make('open')->label('Open')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->url(fn (Form $r) => $r->publicUrl(), true)
                    ->visible(fn (Form $r) => $r->isPublished()),
                Action::make('preview')->label('Preview')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->url(fn (Form $r) => route('admin.forms.preview', $r), true),
                Action::make('emails')->label('Emails')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                    ->url(fn (Form $r) => route('admin.forms.emails', $r), true),
                self::duplicateAction(),
                EditAction::make()->label('Settings'),
            ]);
    }

    /** Copies a form as a new unpublished draft and opens the copy in the builder. */
    public static function duplicateAction(?\Closure $form = null): Action
    {
        $source = fn (?Form $record) => $form ? $form() : $record;

        return Action::make('duplicate')->label('Duplicate')->icon(Heroicon::OutlinedDocumentDuplicate)->color('gray')
            ->modalHeading('Duplicate this form')
            ->modalDescription('The copy gets the same questions, scoring, websites, look and settings. It starts as a draft, so nobody can fill it in until you publish it. Entries are not copied.')
            ->schema([TextInput::make('name')->label('Name of the copy')->required()->maxLength(120)])
            ->fillForm(fn (?Form $record) => ['name' => 'Copy of '.$source($record)->name])
            ->modalSubmitActionLabel('Duplicate')
            ->action(function (array $data, ?Form $record, $livewire) use ($source) {
                $copy = $source($record)->duplicate($data['name']);
                Notification::make()->success()->title('Copy made')->body('You are now editing the copy.')->send();
                $livewire->redirect(self::getUrl('build', ['record' => $copy]));
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListForms::route('/'), 'create' => CreateForm::route('/create'), 'edit' => EditForm::route('/{record}/edit'),
            'build' => BuildForm::route('/{record}/build')];
    }
}
