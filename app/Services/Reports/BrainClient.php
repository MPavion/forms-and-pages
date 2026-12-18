<?php

namespace App\Services\Reports;

use App\Models\Setting;
use App\Support\PublicUrl;
use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads marking criteria from Martin's brain (brain.pavion.net) through its MCP endpoint, with the
 * token entered under Admin > Settings. Only the brain's read tool get-item is used: this app never
 * changes anything in the brain. Items are kept for ten minutes so a busy form does not call it each time.
 */
class BrainClient
{
    /** Tests swap this in: fn (int $id) => ['title' => ..., 'text' => ...]. */
    public static ?Closure $fake = null;

    private ?string $session = null;

    private int $nextId = 1;

    public static function ready(): bool
    {
        return self::$fake !== null || filled(Setting::get('brain_token'));
    }

    public static function url(): string
    {
        return Setting::get('brain_url') ?: (string) config('reports.brain_url');
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{title: string, text: string}>
     */
    public function items(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = Cache::remember('brain-item-'.$id, now()->addMinutes(10), fn () => $this->item((int) $id));
        }

        return $out;
    }

    /** @return array{title: string, text: string} */
    public function item(int $id): array
    {
        if (self::$fake) {
            return (self::$fake)($id);
        }
        if (! self::ready()) {
            throw new RuntimeException('The brain is not connected. Add the brain token under Settings.');
        }
        $result = $this->call('tools/call', ['name' => 'get-item', 'arguments' => ['id' => $id, 'mode' => 'full']]);
        if (! empty($result['isError'])) {
            throw new RuntimeException('The brain could not find item #'.$id.'.');
        }
        $text = trim(collect($result['content'] ?? [])->where('type', 'text')->pluck('text')->implode("\n"));
        if ($text === '') {
            throw new RuntimeException('Brain item #'.$id.' is empty.');
        }
        // The first line is "#123 Title".
        $first = strtok($text, "\n");
        $title = trim((string) preg_replace('/^#\d+\s*/', '', (string) $first)) ?: 'Brain item #'.$id;

        return ['title' => mb_substr($title, 0, 200), 'text' => $text];
    }

    /** One JSON-RPC call, opening the MCP session first. */
    private function call(string $method, array $params): array
    {
        if ($this->session === null) {
            $init = $this->post(['jsonrpc' => '2.0', 'id' => $this->nextId++, 'method' => 'initialize', 'params' => [
                'protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'forms-and-pages', 'version' => '1.0'],
            ]]);
            $this->session = (string) $init->header('Mcp-Session-Id');
            $this->post(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
        }
        $id = $this->nextId++;
        $message = self::message($this->post(['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params]), $id);
        if (isset($message['error'])) {
            throw new RuntimeException('The brain said: '.mb_substr((string) ($message['error']['message'] ?? 'error'), 0, 200));
        }

        return (array) ($message['result'] ?? []);
    }

    private function post(array $body): Response
    {
        $url = self::url();
        PublicUrl::assert($url);
        $response = Http::timeout(30)->withToken((string) Setting::get('brain_token'))
            ->withHeaders(array_filter(['Accept' => 'application/json, text/event-stream', 'Mcp-Session-Id' => $this->session ?: null]))
            ->withOptions(['allow_redirects' => false])->post($url, $body);
        if (in_array($response->status(), [401, 403], true)) {
            throw new RuntimeException('The brain refused the token. Check the brain token under Settings.');
        }
        if (! $response->successful()) {
            throw new RuntimeException('The brain did not answer ('.$response->status().').');
        }

        return $response;
    }

    /** The reply with our id, from a plain JSON answer or an event stream. */
    public static function message(Response $response, int $id): array
    {
        $body = (string) $response->body();
        $candidates = str_contains((string) $response->header('Content-Type'), 'text/event-stream')
            ? collect(preg_split('/\r?\n/', $body))->filter(fn ($l) => str_starts_with($l, 'data:'))->map(fn ($l) => json_decode(trim(substr($l, 5)), true))->all()
            : [json_decode($body, true)];
        foreach ($candidates as $c) {
            if (is_array($c) && ($c['id'] ?? null) === $id) {
                return $c;
            }
        }

        throw new RuntimeException('The brain sent an answer we could not read.');
    }
}
