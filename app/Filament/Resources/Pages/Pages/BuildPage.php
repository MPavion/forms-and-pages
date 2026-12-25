<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Sites\SiteResource;
use App\Models\Form;
use App\Models\Page as BuiltPage;
use App\Models\Site;
use App\Services\Pages\PagePictures;
use App\Services\Pages\PageRenderer;
use App\Services\Pages\PageSchema;
use App\Support\CurrentWorkspace;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Renderless;

/**
 * The page builder, sister to the form builder (Forms\Pages\BuildForm) and with the same habits: sections along the
 * top, the page in the middle, settings on the right. It edits the draft; Publish makes it live. The work happens in
 * the browser (resources/builder/page-builder.js); this page loads and saves the draft and draws sections for it.
 */
class BuildPage extends Page
{
    use InteractsWithRecord;

    protected static string $resource = PageResource::class;

    protected string $view = 'filament.pages.build';

    protected Width|string|null $maxContentWidth = Width::Full;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->page()->name;
    }

    public function getBreadcrumb(): string
    {
        return 'Builder';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')->label('Open live page')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->visible(fn () => $this->page()->isPublished())->url(fn () => $this->page()->url(), true),
            PageResource::duplicateAction(fn () => $this->page()),
            Action::make('unpublish')->label('Take offline')->icon(Heroicon::OutlinedEyeSlash)->color('gray')->requiresConfirmation()
                ->modalDescription('The page\'s address stops working until you publish it again. The draft is kept.')
                ->visible(fn () => $this->page()->isPublished())
                ->action(function () {
                    $this->page()->unpublish();
                    Notification::make()->success()->title('The page is offline')->send();
                    $this->redirect(PageResource::getUrl('build', ['record' => $this->page()]));
                }),
        ];
    }

    /** Everything the builder needs to start, read by the browser. */
    public function builderConfig(): array
    {
        $page = $this->page();
        $content = PageSchema::clean($page->content);

        return [
            'page' => $content + ['meta' => ['name' => $page->name, 'slug' => $page->slug, 'site_id' => $page->site_id]],
            'types' => PageSchema::SECTIONS,
            'starters' => collect(PageSchema::SECTIONS)->keys()->mapWithKeys(fn ($t) => [$t => PageSchema::clean(['sections' => [PageSchema::starter($t)]])['sections'][0]])->all(),
            'backgrounds' => PageSchema::BACKGROUNDS,
            'limits' => ['sections' => PageSchema::MAX_SECTIONS, 'items' => PageSchema::MAX_ITEMS],
            'forms' => Form::where('workspace_id', $page->workspace_id)->orderBy('name')->get(['name', 'slug', 'active', 'published_version_id'])
                ->map(fn (Form $f) => ['slug' => $f->slug, 'name' => $f->name, 'live' => $f->active && $f->isPublished()])->all(),
            'sites' => Site::where('workspace_id', $page->workspace_id)->orderBy('name')->get()
                ->map(fn (Site $s) => ['id' => $s->id, 'name' => $s->name, 'booking' => $s->booking_url, 'edit' => SiteResource::getUrl('edit', ['record' => $s])])->all(),
            'addressStart' => preg_replace('#[^/]+$#', '', $page->url()),
            'pictures' => PagePictures::choices($page->workspace_id),
            'uploadUrl' => route('admin.pages.upload', absolute: false),
            'previewUrl' => route('admin.built-pages.preview', $page, false),
            'published' => $page->isPublished(),
            'unpublished' => $page->hasUnpublishedChanges(),
            'problems' => $page->problems(),
        ];
    }

    /** Draws the sections that changed, exactly as the live page does. Nothing is saved. */
    #[Renderless]
    public function drawSections(string $json, array $ids): array
    {
        $raw = json_decode($json, true) ?: [];
        $page = $this->withMeta($this->page()->replicate(), $raw);
        $r = new PageRenderer($page, PageSchema::clean($raw), PageRenderer::EDIT);

        return ['html' => $r->sections(array_values(array_filter($ids, 'is_string'))), 'vars' => $r->vars(),
            'top' => view('pages.frame-top', ['r' => $r])->render(), 'end' => view('pages.frame-end', ['r' => $r])->render()];
    }

    /** Saves the draft. Sent as JSON text so deep values are never cut short. */
    #[Renderless]
    public function saveDraft(string $json): array
    {
        $raw = json_decode($json, true);
        if (! is_array($raw)) {
            return ['ok' => false, 'error' => 'It could not be saved. Please reload the page and try again.'];
        }
        $page = $this->withMeta($this->page(), $raw);
        $slug = $raw['meta']['slug'] ?? '';
        $error = null;
        if ($slug !== $page->slug) { // everything else is saved even when the new address can't be used
            if (! is_string($slug) || strlen($slug) > 80 || ! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
                $error = 'Use only small letters, numbers and dashes in the web address.';
            } elseif (BuiltPage::where('slug', $slug)->exists()) {
                $error = 'Another page already has that web address.';
            } else {
                $page->slug = $slug;
            }
        }
        $page->content = PageSchema::clean($raw);
        $page->save();

        return ['ok' => true, 'slugError' => $error, 'unpublished' => $page->hasUnpublishedChanges(), 'problems' => $page->problems(), 'url' => $page->url()];
    }

    /** Saves and makes the page live. */
    #[Renderless]
    public function publishDraft(string $json): array
    {
        $saved = $this->saveDraft($json);
        if (! $saved['ok'] || $saved['problems'] || $saved['slugError']) {
            return $saved + ['live' => false];
        }
        $this->page()->publish(auth()->user());

        return ['unpublished' => false, 'live' => true] + $saved;
    }

    /** The name and website from the settings on the right. A website of another account is ignored. */
    private function withMeta(BuiltPage $page, array $raw): BuiltPage
    {
        $meta = is_array($raw['meta'] ?? null) ? $raw['meta'] : [];
        $page->name = PageSchema::line($meta['name'] ?? '', 120) ?: $page->name;
        $site = Site::where('workspace_id', CurrentWorkspace::id())->find(is_numeric($meta['site_id'] ?? null) ? (int) $meta['site_id'] : 0);
        if ($site && $site->id !== $page->site_id) {
            $page->site()->associate($site);
        }

        return $page;
    }

    private function page(): BuiltPage
    {
        /** @var BuiltPage */
        return $this->getRecord();
    }
}
