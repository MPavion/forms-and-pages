<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Services\Pages\PagePictures;
use App\Services\Pages\PageRenderer;
use App\Services\Pages\PageSchema;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pages made in the page builder: the live page, its pictures, and the builder's preview, script and style files. */
class PageController extends Controller
{
    /** Files the builder loads, by name. Served under /admin, which reaches this app wherever the admin does. */
    private const ASSETS = [
        'page-builder.js' => ['resources/builder/page-builder.js', 'application/javascript'],
        'page-builder.css' => ['resources/builder/page-builder.css', 'text/css'],
        'page.css' => ['resources/pages/page.css', 'text/css'],
        'tiptap.js' => ['public/vendor/tiptap/tiptap.min.js', 'application/javascript'],
    ];

    public function show(string $page)
    {
        $page = Page::with('site')->where('slug', $page)->whereNotNull('published')->firstOrFail();
        $response = $this->page($page, $page->published, PageRenderer::LIVE)->header('Content-Security-Policy', "frame-ancestors 'self'");

        return $page->published['seo']['hidden'] ?? false ? $response->header('X-Robots-Tag', 'noindex') : $response;
    }

    /** The saved draft as people will see it. */
    public function preview(Request $request, Page $page)
    {
        abort_unless($request->user()?->is_admin && $request->user()->workspace_id === $page->workspace_id, 403);

        return $this->page($page, PageSchema::clean($page->content), PageRenderer::PREVIEW)
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Content-Security-Policy', "frame-ancestors 'self'");
    }

    private function page(Page $page, array $content, string $mode)
    {
        return response()->view('pages.page', ['r' => new PageRenderer($page, $content, $mode), 'preview' => $mode !== PageRenderer::LIVE,
            'css' => file_get_contents(resource_path('pages/page.css'))]);
    }

    public function picture(string $name)
    {
        $path = PagePictures::path($name);
        abort_unless($path && is_file($path), 404);

        return response()->file($path, ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function upload(Request $request): JsonResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        $request->validate(['picture' => ['required', 'file', 'max:15360', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=9000,max_height=9000']],
            ['picture.*' => 'Please choose a JPG, PNG or WebP picture of up to 15 MB.']);
        $url = PagePictures::store($request->file('picture'), CurrentWorkspace::id());

        return $url ? response()->json(['url' => $url]) : response()->json(['message' => 'That picture could not be read. Please try another.'], 422);
    }

    public function asset(string $name)
    {
        abort_unless(isset(self::ASSETS[$name]), 404);
        [$path, $type] = self::ASSETS[$name];

        return response()->file(base_path($path), ['Content-Type' => $type.'; charset=utf-8', 'Cache-Control' => 'public, max-age=604800']);
    }

    public static function assetUrl(string $name): string
    {
        return route('admin.pages.asset', $name).'?v='.@filemtime(base_path(self::ASSETS[$name][0]));
    }
}
