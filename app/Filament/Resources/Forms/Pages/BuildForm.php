<?php

namespace App\Filament\Resources\Forms\Pages;

use App\Filament\Resources\Entries\EntryResource;
use App\Filament\Resources\Forms\FormResource;
use App\Models\Form;
use App\Services\Forms\FormBuilder;
use App\Services\Forms\FormSchema;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Renderless;

/**
 * The drag-and-drop builder: fields on the left, the form in the middle, settings on the right. It edits the
 * draft only; Publish makes it live, exactly as on the edit page. Most of the work happens in the browser
 * (resources/builder/form-builder.js); this page loads the draft and saves it.
 */
class BuildForm extends Page
{
    use InteractsWithRecord;

    protected static string $resource = FormResource::class;

    protected string $view = 'filament.forms.build';

    protected Width|string|null $maxContentWidth = Width::Full;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->form()->name;
    }

    public function getBreadcrumb(): string
    {
        return 'Builder';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('settings')->label('Form settings')->icon(Heroicon::OutlinedCog6Tooth)->color('gray')
                ->url(fn () => FormResource::getUrl('edit', ['record' => $this->form()])),
            Action::make('entries')->label('Entries')->icon(Heroicon::OutlinedInboxStack)->color('gray')
                ->url(fn () => EntryResource::getUrl('index').'?filters[form_id][value]='.$this->form()->id),
            Action::make('open')->label('Open live form')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->visible(fn () => $this->form()->isPublished())->url(fn () => $this->form()->publicUrl(), true),
            FormResource::duplicateAction(fn () => $this->form()),
        ];
    }

    /** Everything the builder needs to start, read by the browser. */
    public function builderConfig(): array
    {
        $form = $this->form();
        $types = collect(FormSchema::TYPES);

        return [
            'steps' => $form->steps ?? [],
            'lockedKeys' => FormBuilder::lockedKeys($form),
            'types' => $types->all(),
            'groups' => collect(FormBuilder::GROUPS)->map(fn ($keys) => array_values(array_filter($keys, fn ($k) => $types->has($k))))->all(),
            'choiceTypes' => FormSchema::CHOICE_TYPES,
            'prefill' => FormSchema::PREFILL,
            'hiddenSources' => FormSchema::HIDDEN_SOURCES,
            'placeholderTypes' => FormSchema::PLACEHOLDER_TYPES,
            'checks' => ['length' => FormSchema::LENGTH_TYPES, 'ticks' => FormSchema::TICK_TYPES, 'sameAs' => FormSchema::SAME_AS_TYPES],
            'icons' => FormSchema::ICONS,
            'limits' => ['steps' => FormSchema::MAX_STEPS, 'fields' => FormSchema::MAX_FIELDS_PER_STEP, 'options' => FormSchema::MAX_OPTIONS, 'dropdownOptions' => FormSchema::MAX_DROPDOWN_OPTIONS],
            'scored' => (bool) $form->scoring,
            'unpublished' => $form->hasUnpublishedChanges(),
            'published' => $form->isPublished(),
            'site' => $form->allSites()->pluck('name')->implode(', '),
            'colour' => $form->colour(),
            'previewUrl' => route('admin.forms.preview', $form),
            'sites' => $form->allSites()->map(fn ($s) => ['slug' => $s->slug, 'name' => $s->name])->values()->all(),
            'formId' => $form->id,
        ];
    }

    /** Saves the builder's steps as the draft. Sent as JSON text so deep rules are never cut short. */
    #[Renderless]
    public function saveDraft(string $json): array
    {
        return FormBuilder::save($this->form(), json_decode($json, true));
    }

    /** Saves and makes the questions live. */
    #[Renderless]
    public function publishDraft(string $json): array
    {
        $form = $this->form();
        $saved = FormBuilder::save($form, json_decode($json, true));
        if (! $saved['ok']) {
            return $saved;
        }
        $version = $form->hasUnpublishedChanges() ? $form->publish(auth()->user()) : $form->publishedVersion;

        return $saved + ['version' => $version?->number, 'lockedKeys' => FormBuilder::lockedKeys($form->refresh()), 'unpublished' => false];
    }

    private function form(): Form
    {
        /** @var Form */
        return $this->getRecord();
    }
}
