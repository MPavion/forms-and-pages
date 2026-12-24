<?php

namespace App\Http\Controllers\Api;

use App\Filament\Resources\LandingPages\LandingPageResource;
use App\Models\Entry;
use App\Models\Form;
use App\Models\LandingPage;
use App\Models\ReportGuide;
use App\Models\Site;
use App\Models\Workspace;
use App\Services\Forms\LandingContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * For YEUK Marketing (Martin, 2026-12-22): it drafts a self-assessment and its landing page, then reads how many people
 * started and finished for each campaign link, and which link brought an enquiry. Forms are drafted exactly as the brain drafts them, but with YEUK's own
 * key, which opens nothing about the people who answered. Martin publishes in the admin.
 */
class PlannerController extends BrainController
{
    /** A tick box with this key becomes the form's newsletter box (sent to Notifuse only when ticked). */
    public const NEWSLETTER_KEY = 'newsletter';

    public function format(Request $request): JsonResponse
    {
        return response()->json(parent::format($request)->getData(true) + ['page' => LandingContent::SHAPE, 'newsletter_key' => self::NEWSLETTER_KEY]);
    }

    /** Self-assessments and quizzes only, so YEUK can show which ones are being promoted. Other forms are not listed. */
    public function forms(Request $request): JsonResponse
    {
        $this->workspace($request);
        $request->query->set('category', 'self_assessment');

        return parent::forms($request);
    }

    public function create(Request $request): JsonResponse
    {
        $res = parent::create($request);
        if ($res->getStatusCode() === 201) {
            $this->linkNewsletterBox($this->formFor($request, $res->getData()->slug));
        }

        return $res;
    }

    public function update(Request $request, string $slug): JsonResponse
    {
        $res = parent::update($request, $slug);
        if ($res->isSuccessful()) {
            $this->linkNewsletterBox($this->formFor($request, $slug));
        }

        return $res;
    }

    /** Saves the landing page's draft. The live page stays as it is until Martin publishes. */
    public function savePage(Request $request, string $slug): JsonResponse
    {
        $form = $this->formFor($request, $slug);
        $request->validate(['headline' => ['required', 'string', 'max:160'], 'bullets' => ['sometimes', 'nullable', 'array'], 'faq' => ['sometimes', 'nullable', 'array']]);
        $page = $form->landingPage ?? new LandingPage(['form_id' => $form->id, 'made_by_ai' => $this->client($request)]);
        $page->fill(['content' => LandingContent::clean($request->all())])->save();
        Log::info('YEUK saved a landing page draft', ['form' => $form->id]);

        return response()->json($this->pageCard($page->setRelation('form', $form)), $page->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Totals only, for each campaign and source (the utm tags on the link people followed). A person who opened the form
     * counts as started. ?campaign= keeps to one campaign.
     */
    public function totals(Request $request, string $slug): JsonResponse
    {
        $form = $this->formFor($request, $slug);
        $only = is_string($request->query('campaign')) ? $request->query('campaign') : null;
        $box = $form->reportGuide?->newsletter_field;
        $rows = [];
        foreach (Entry::where('form_id', $form->id)->with('version')->lazyById(200) as $e) {
            $campaign = (string) ($e->meta['utm_campaign'] ?? '');
            if ($only !== null && $campaign !== $only) {
                continue;
            }
            $source = (string) ($e->meta['utm_source'] ?? '');
            $medium = (string) ($e->meta['utm_medium'] ?? '');
            $row = &$rows[json_encode([$campaign, $source, $medium])];
            $row ??= ['campaign' => $campaign, 'source' => $source, 'medium' => $medium, 'started' => 0, 'finished' => 0, 'signups' => 0];
            $row['started']++;
            if ($e->isDone()) {
                $row['finished']++;
                $row['signups'] += $box && ReportGuide::ticked($e->setRelation('form', $form), $box) ? 1 : 0;
            }
            unset($row);
        }

        return response()->json(['form' => $form->slug, 'totals' => array_values($rows)]);
    }

    /**
     * Which tagged link brought each finished form, so YEUK can show the post behind an enquiry. One row per entry: a number
     * to tell them apart, when, and the link's tags. Entries that came without tags and private forms are left out.
     * ?site= is needed. ?since= is a date, 90 days back at most (the default).
     */
    public function enquiries(Request $request): JsonResponse
    {
        $ws = $this->workspace($request);
        $data = $request->validate(['site' => ['required', 'string'], 'since' => ['sometimes', 'date']]);
        $site = Site::where('workspace_id', $ws->id)->where('slug', $data['site'])->firstOrFail();
        $since = max(Carbon::parse($data['since'] ?? now()->subDays(90)), now()->subDays(90));
        $entries = Entry::whereIn('status', ['completed', 'awaiting_documents'])->where('completed_at', '>=', $since)
            ->whereHas('form', fn (Builder $f) => $f->where('workspace_id', $ws->id)->where('private_answers', false))
            ->where(fn (Builder $e) => $e->where('site_id', $site->id)
                ->orWhere(fn (Builder $w) => $w->whereNull('site_id')->whereHas('form', fn (Builder $f) => $f->where('site_id', $site->id))))
            ->with('form.reportGuide', 'version');
        $rows = [];
        foreach ($entries->lazyById(200) as $e) {
            $tags = array_map(fn (string $k) => $this->tag($e->meta[$k] ?? null), ['source' => 'utm_source', 'medium' => 'utm_medium', 'campaign' => 'utm_campaign', 'content' => 'utm_content']);
            $box = $e->form->reportGuide?->newsletter_field;
            $quiz = $e->form->category === 'self_assessment'; // finishing a quiz is no enquiry, joining the newsletter from it is a sign-up
            if (! array_filter($tags) || ($quiz && ! ($box && ReportGuide::ticked($e, $box)))) {
                continue;
            }
            $rows[] = ['id' => $e->id, 'form' => $e->form->slug, 'kind' => $quiz ? 'signup' : 'enquiry', 'at' => $e->completed_at->toIso8601String()] + $tags;
        }

        return response()->json(['enquiries' => $rows]);
    }

    /** A tag comes from the address in someone's browser, so only plain short words are passed on, never an email address. */
    private function tag(mixed $v): string
    {
        return is_string($v) && preg_match('/^[\w. -]{1,60}$/D', $v) ? $v : '';
    }

    protected function card(Form $f): array
    {
        return parent::card($f) + ['page' => $f->landingPage ? $this->pageCard($f->landingPage->setRelation('form', $f)) : null];
    }

    private function pageCard(LandingPage $p): array
    {
        return ['state' => $p->state(), 'live' => $p->isLive(), 'url' => $p->isLive() ? $p->url() : null, 'content' => LandingContent::clean($p->content),
            'problems' => $p->problems(), 'preview_url' => route('admin.pages.preview', $p),
            'admin_url' => LandingPageResource::getUrl('edit', ['record' => $p], panel: 'admin')];
    }

    /** A drafted newsletter box works without Martin setting it by hand. A box he chose himself is kept. */
    private function linkNewsletterBox(Form $form): void
    {
        $has = collect($form->steps)->flatMap(fn ($s) => $s['fields'] ?? [])
            ->contains(fn ($f) => ($f['key'] ?? null) === self::NEWSLETTER_KEY && ($f['type'] ?? null) === 'checkbox');
        if (! $has || $form->reportGuide?->newsletter_field) {
            return;
        }
        $guide = $form->reportGuide ?? new ReportGuide(['active' => false]);
        $guide->form()->associate($form);
        $guide->newsletter_field = self::NEWSLETTER_KEY;
        $guide->save();
    }

    protected function workspace(Request $request): Workspace
    {
        $ws = Workspace::forPlannerKey($request->bearerToken());
        abort_unless($ws, 401, 'A valid YEUK Marketing key is needed.');

        return $ws;
    }

    protected function client(Request $request): string
    {
        return 'yeuk';
    }
}
