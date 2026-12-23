<?php

namespace App\Http\Controllers\Api;

use App\Filament\Resources\LandingPages\LandingPageResource;
use App\Models\Entry;
use App\Models\Form;
use App\Models\LandingPage;
use App\Models\ReportGuide;
use App\Models\Workspace;
use App\Services\Forms\LandingContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * For YEUK Marketing (Martin, 2026-12-22): it drafts a self-assessment and its landing page, then reads how many people
 * started and finished for each campaign link. Forms are drafted exactly as the brain drafts them, but with YEUK's own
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
