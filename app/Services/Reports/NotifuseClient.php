<?php

namespace App\Services\Reports;

use App\Models\Entry;
use App\Models\ReportGuide;
use App\Models\Setting;
use App\Models\Site;
use App\Support\PublicUrl;
use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sends a finished survey to Notifuse, Martin's newsletter app (mail.pavion.net), so newsletters can be personalised
 * and grouped by result. Only for people who ticked the guide's newsletter box, and only to the address they typed.
 *
 * All of a person's surveys live in one Notifuse contact field (custom_json_1 unless Settings say otherwise), one
 * section per survey, so the 20 spare fields never run out: {"personality": {"form": ..., "finished": ..., "result": ...,
 * "results": [...], "scores": {...}, "link": ...}, "adhd": {...}}. Each survey also adds them to its own list.
 * Their full answers stay in Forms and Pages; they go to Notifuse only when the guide says so.
 */
class NotifuseClient
{
    /** Tests swap this in: fn (string $method, string $path, array $data) => array|null (null = not found). */
    public static ?Closure $fake = null;

    public const FIELDS = ['custom_json_1', 'custom_json_2', 'custom_json_3', 'custom_json_4', 'custom_json_5'];

    /** Whether a website's newsletter (or, with none given, the one under Settings) can be reached. */
    public static function ready(?Site $site = null): bool
    {
        [$workspace, $key] = self::account($site);

        return self::$fake !== null || (filled($key) && filled($workspace) && filled(Setting::get('notifuse_url')));
    }

    /**
     * The workspace and key to use: the website's own workspace, else the one under Settings. A website with a
     * workspace but no key uses the key under Settings (one Notifuse key can open several workspaces).
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function account(?Site $site): array
    {
        return filled($site?->notifuse_workspace_id)
            ? [trim($site->notifuse_workspace_id), $site->notifuse_api_key ?: Setting::get('notifuse_api_key')]
            : [Setting::get('notifuse_workspace_id'), Setting::get('notifuse_api_key')];
    }

    /** The website the person used, whose newsletter they agreed to. */
    private static function siteOf(Entry $entry): ?Site
    {
        return $entry->site ?? $entry->form->site;
    }

    public static function field(): string
    {
        $f = (string) Setting::get('notifuse_field');

        return in_array($f, self::FIELDS, true) ? $f : 'custom_json_1';
    }

    /** Why this entry does not go to Notifuse, or null when it should. */
    public function why(Entry $entry, ?ReportGuide $guide): ?string
    {
        if (! $guide || ! $guide->newsletter_field) {
            return 'No newsletter box is chosen on this form\'s report guide.';
        }
        if ($entry->form->private_answers) {
            return 'This form is private.';
        }
        if (! $entry->isDone()) {
            return 'They have not finished.';
        }
        if (! ReportGuide::ticked($entry, $guide->newsletter_field)) {
            return 'They did not tick the newsletter box.';
        }
        $email = app(ReportDesk::class)->typedEmail($entry);
        if (! $email) {
            return 'They did not type an email address.';
        }
        if ($entry->form->workspace->suppresses($email)) {
            return 'Their address is on the do-not-email list.';
        }
        if (! self::ready(self::siteOf($entry))) {
            return 'Notifuse is not connected. Add its address, workspace and API key under Settings, or a workspace on the website.';
        }

        return null;
    }

    /** The section for this survey. */
    public function section(Entry $entry, ReportGuide $guide): array
    {
        $scores = $entry->hasResults() ? $entry->scores : null;
        $results = collect($scores['results'] ?? []);
        $section = [
            'form' => $entry->form->name,
            'finished' => ($entry->completed_at ?? now())->toIso8601String(),
            'result' => $results->first()['title'] ?? null,
            'results' => $results->pluck('title')->filter()->values()->all(),
            'scores' => (object) collect($scores['totals'] ?? [])->map(fn ($t) => $t['score'] ?? null)->all(),
            'max' => (object) collect($scores['totals'] ?? [])->map(fn ($t) => $t['max'] ?? null)->all(),
            'link' => $entry->url(),
            'agreed' => ReportGuide::tickWording($entry, $guide->newsletter_field),
        ];
        if ($guide->notifuse_answers) {
            $section['answers'] = (object) collect(app(ReportDesk::class)->answerPairs($entry))->all();
        }

        return $section;
    }

    /** Adds or updates the contact, merges this survey into their assessments field, and puts them on the survey's list. */
    public function sync(Entry $entry, ReportGuide $guide): void
    {
        if (($why = $this->why($entry, $guide)) !== null) {
            throw new RuntimeException($why);
        }
        $email = (string) app(ReportDesk::class)->typedEmail($entry);
        [$workspace, $key] = self::account(self::siteOf($entry));
        $workspace = (string) ($workspace ?: 'test');
        $field = self::field();

        $existing = $this->request('GET', 'contacts.getByEmail', ['workspace_id' => $workspace, 'email' => $email], $key);
        $assessments = $existing['contact'][$field] ?? [];
        if (is_string($assessments)) {
            $assessments = json_decode($assessments, true) ?: [];
        }
        $assessments = is_array($assessments) && ! array_is_list($assessments) ? $assessments : [];
        $assessments[$guide->notifuseKey()] = $this->section($entry, $guide);

        $contact = array_filter(['email' => $email, 'first_name' => app(ReportDesk::class)->firstName($entry) ?: null]);
        $contact[$field] = $assessments;
        $this->request('POST', 'contacts.upsert', ['workspace_id' => $workspace, 'contact' => $contact], $key);
        if ($guide->notifuse_list) {
            $this->request('POST', 'lists.subscribe', ['workspace_id' => $workspace, 'contact' => ['email' => $email], 'list_ids' => [trim($guide->notifuse_list)]], $key);
        }
    }

    /** Checks a website's connection, or the one under Settings: reads the workspace's lists. */
    public function check(?Site $site = null): string
    {
        [$workspace, $key] = self::account($site);
        $r = $this->request('GET', 'lists.list', ['workspace_id' => (string) $workspace], $key);
        $lists = collect($r['lists'] ?? [])->map(fn ($l) => ($l['name'] ?? '?').' ('.($l['id'] ?? '?').')');

        return $lists->isEmpty() ? 'Connected. The workspace has no lists yet.' : 'Connected. Lists: '.$lists->implode(', ');
    }

    /** @return array|null null when Notifuse says not found */
    private function request(string $method, string $path, array $data, ?string $key): ?array
    {
        if (self::$fake) {
            return (self::$fake)($method, $path, $data, $key);
        }
        $url = rtrim((string) Setting::get('notifuse_url'), '/').'/api/'.$path;
        PublicUrl::assert($url);
        $http = Http::timeout(30)->withToken((string) $key)->acceptJson()->withOptions(['allow_redirects' => false]);
        /** @var Response $response */
        $response = $method === 'GET' ? $http->get($url, $data) : $http->post($url, $data);
        if ($response->status() === 404 && $method === 'GET') {
            return null;
        }
        if (in_array($response->status(), [401, 403], true)) {
            throw new RuntimeException('Notifuse refused the API key. Check it under Settings.');
        }
        if (! $response->successful()) {
            throw new RuntimeException('Notifuse said: '.mb_substr((string) ($response->json('error') ?? $response->status()), 0, 200));
        }
        $json = $response->json();
        if (is_array($json) && ($json['action'] ?? null) === 'error') {
            throw new RuntimeException('Notifuse said: '.mb_substr((string) ($json['error'] ?? 'error'), 0, 200));
        }

        return is_array($json) ? $json : [];
    }
}
