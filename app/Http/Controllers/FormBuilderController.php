<?php

namespace App\Http\Controllers;

use App\Models\Form;
use App\Models\LandingPage;
use App\Services\Forms\EmailPreviews;
use App\Services\Forms\FormSchema;
use App\Services\Forms\LandingContent;
use Illuminate\Http\Request;

/**
 * The builder's preview, and the script, style and font files of the builder and the admin's look. Both live under /admin so they work wherever the admin does
 * (on formsandpages.com only /admin and a few Filament paths reach this app).
 */
class FormBuilderController extends Controller
{
    /** Files the builder and its preview load, by name. */
    private const ASSETS = [
        'form-builder.js' => ['resources/builder/form-builder.js', 'application/javascript'],
        'form-builder.css' => ['resources/builder/form-builder.css', 'text/css'],
        'sortable.js' => ['public/vendor/sortablejs/Sortable.min.js', 'application/javascript'],
        'survey.js' => ['public/vendor/surveyjs/survey.core.min.js', 'application/javascript'],
        'survey-ui.js' => ['public/vendor/surveyjs/survey-js-ui.min.js', 'application/javascript'],
        'survey.css' => ['public/vendor/surveyjs/survey-core.min.css', 'text/css'],
        'sketch.css' => ['resources/forms/sketch.css', 'text/css'],
        'patrick-hand.woff2' => ['resources/builder/fonts/patrick-hand-latin.woff2', 'font/woff2'],
    ];

    /** The saved draft as people will see it, for the builder's Preview. Nothing typed here is saved. */
    public function preview(Request $request, Form $form)
    {
        $user = $request->user();
        abort_unless($user?->is_admin && $user->workspace_id === $form->workspace_id, 403);
        $steps = $form->steps ?? [];
        $form->forSite($form->siteBySlug(is_string($request->query('site')) ? $request->query('site') : null)); // ?site= previews another website's look

        return response()->view('forms.preview', [
            'form' => $form, 'layoutSteps' => $steps,
            'cfg' => ['survey' => $form->withButtons(FormSchema::toSurvey($steps)), 'answers' => (object) FormSchema::startingAnswers($steps), 'colour' => $form->colour()],
        ])->header('X-Robots-Tag', 'noindex, nofollow')->header('Content-Security-Policy', "frame-ancestors 'self'");
    }

    /** Every email this form sends, with made-up answers, from the saved draft. Nothing is sent. */
    public function emails(Request $request, Form $form)
    {
        $user = $request->user();
        abort_unless($user?->is_admin && $user->workspace_id === $form->workspace_id, 403);
        $site = $form->siteBySlug(is_string($request->query('site')) ? $request->query('site') : null);

        return response()->view('forms.emails', ['form' => $form, 'site' => $site, 'emails' => app(EmailPreviews::class)->for($form, $site)])
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Content-Security-Policy', "frame-ancestors 'self'");
    }

    /** A landing page's saved draft as people will see it. The start button does nothing here. */
    public function pagePreview(Request $request, LandingPage $page)
    {
        $form = $page->form;
        $user = $request->user();
        abort_unless($user?->is_admin && $user->workspace_id === $form->workspace_id, 403);
        $site = $form->siteBySlug(is_string($request->query('site')) ? $request->query('site') : null);
        $form->forSite($site);

        return response()->view('forms.landing', ['form' => $form, 'c' => LandingContent::clean($page->content), 'preview' => true,
            'site' => $site, 'startUrl' => '#assessment', 'pageUrl' => $page->url($site)])
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Content-Security-Policy', "frame-ancestors 'self'");
    }

    public function asset(string $name)
    {
        abort_unless(isset(self::ASSETS[$name]), 404);
        [$path, $type] = self::ASSETS[$name];

        return response()->file(base_path($path), ['Content-Type' => $type.(str_starts_with($type, 'font/') ? '' : '; charset=utf-8'), 'Cache-Control' => 'public, max-age=604800']);
    }

    /** The address of a builder file, with its change time so browsers fetch a new copy after an update. */
    public static function assetUrl(string $name): string
    {
        return route('admin.builder.asset', $name).'?v='.@filemtime(base_path(self::ASSETS[$name][0]));
    }
}
