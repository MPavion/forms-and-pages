<?php

namespace App\Services\Ai;

use Anthropic\Client as AnthropicClient;
use App\Models\AiUsage;
use App\Models\Setting;
use Closure;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * One way to ask Claude, Gemini or ChatGPT for a JSON answer that fits a schema. Keys are entered under
 * Admin > Settings. Every call is counted in AiUsage (tokens and cost), which the monthly cap reads.
 * Claude is called through Anthropic's own PHP library; Gemini and ChatGPT through their web APIs.
 */
class AiClient
{
    public const KEY_SETTINGS = ['anthropic' => 'anthropic_api_key', 'gemini' => 'gemini_api_key', 'openai' => 'openai_api_key'];

    /** Tests swap this in: fn (string $provider, string $model, string $system, string $prompt, array $schema) => AiReply. */
    public static ?Closure $fake = null;

    /** Tests swap in a Guzzle client with canned answers, to check what the Anthropic library really sends. */
    public static ?GuzzleClient $anthropicTransport = null;

    public static function hasKey(string $provider): bool
    {
        return self::$fake !== null || filled(Setting::get(self::KEY_SETTINGS[$provider] ?? ''));
    }

    /** Asks for one JSON object. Throws with a plain reason when it cannot get one. */
    public function json(string $provider, string $model, string $system, string $prompt, array $schema, int $maxTokens = 8000): AiReply
    {
        if (self::$fake) {
            $reply = (self::$fake)($provider, $model, $system, $prompt, $schema);
        } else {
            $key = Setting::get(self::KEY_SETTINGS[$provider] ?? '') ?? throw new RuntimeException('There is no key for '.$provider.' under Settings.');
            $reply = match ($provider) {
                'anthropic' => $this->anthropic($key, $model, $system, $prompt, $schema, $maxTokens),
                'gemini' => $this->gemini($key, $model, $system, $prompt, $schema, $maxTokens),
                'openai' => $this->openai($key, $model, $system, $prompt, $schema, $maxTokens),
                default => throw new RuntimeException('Unknown AI provider '.$provider.'.'),
            };
        }
        $reply->costMicroUsd = AiUsage::record($reply->provider, $reply->model, $reply->inputTokens, $reply->outputTokens);

        return $reply;
    }

    private function anthropic(string $key, string $model, string $system, string $prompt, array $schema, int $maxTokens): AiReply
    {
        $client = new AnthropicClient(apiKey: $key, requestOptions: ['transporter' => self::$anthropicTransport ?? new GuzzleClient(['timeout' => 240]), 'maxRetries' => 2]);
        // Server-side fallback: if the model declines for policy reasons, Anthropic retries on its default substitute model.
        $message = $client->beta->messages->create(
            model: $model,
            maxTokens: $maxTokens,
            system: $system,
            messages: [['role' => 'user', 'content' => $prompt]],
            outputConfig: ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );
        $stop = $message->stopReason instanceof \BackedEnum ? $message->stopReason->value : (string) $message->stopReason;
        if ($stop === 'refusal') {
            throw new RuntimeException('Claude declined to write this report.');
        }
        if ($stop === 'max_tokens') {
            throw new RuntimeException('Claude ran out of room before the report was finished.');
        }
        $text = '';
        foreach ($message->content as $block) {
            if (($block->type ?? null) === 'text') {
                $text .= $block->text;
            }
        }
        $usage = $message->usage;
        // Cache writes and reads are counted as plain input, which keeps the cost estimate on the safe side.
        $input = (int) $usage->inputTokens + (int) ($usage->cacheCreationInputTokens ?? 0) + (int) ($usage->cacheReadInputTokens ?? 0);

        return new AiReply(self::decode($text, 'Claude'), 'anthropic', (string) ($message->model ?: $model), $input, (int) $usage->outputTokens);
    }

    private function gemini(string $key, string $model, string $system, string $prompt, array $schema, int $maxTokens): AiReply
    {
        $response = Http::timeout(240)->retry(2, 3000, throw: false)->withHeaders(['x-goog-api-key' => $key])
            ->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent', [
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'responseJsonSchema' => $schema, 'maxOutputTokens' => $maxTokens],
            ]);
        if (! $response->successful()) {
            throw new RuntimeException('Gemini said no ('.$response->status().'): '.mb_substr((string) $response->json('error.message'), 0, 200));
        }
        $candidate = $response->json('candidates.0', []);
        if (($candidate['finishReason'] ?? '') === 'MAX_TOKENS') {
            throw new RuntimeException('Gemini ran out of room before the report was finished.');
        }
        $text = collect($candidate['content']['parts'] ?? [])->reject(fn ($p) => ! empty($p['thought']))->pluck('text')->implode('');
        $usage = $response->json('usageMetadata', []);

        return new AiReply(self::decode($text, 'Gemini'), 'gemini', $model, (int) ($usage['promptTokenCount'] ?? 0),
            (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0));
    }

    private function openai(string $key, string $model, string $system, string $prompt, array $schema, int $maxTokens): AiReply
    {
        $response = Http::timeout(240)->retry(2, 3000, throw: false)->withToken($key)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => $model,
                'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $prompt]],
                'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'report', 'strict' => true, 'schema' => $schema]],
                'max_completion_tokens' => $maxTokens,
            ]);
        if (! $response->successful()) {
            throw new RuntimeException('ChatGPT said no ('.$response->status().'): '.mb_substr((string) $response->json('error.message'), 0, 200));
        }
        $choice = $response->json('choices.0', []);
        if (filled($choice['message']['refusal'] ?? null)) {
            throw new RuntimeException('ChatGPT declined to write this report.');
        }
        if (($choice['finish_reason'] ?? '') === 'length') {
            throw new RuntimeException('ChatGPT ran out of room before the report was finished.');
        }
        $usage = $response->json('usage', []);

        return new AiReply(self::decode((string) ($choice['message']['content'] ?? ''), 'ChatGPT'), 'openai', (string) ($response->json('model') ?: $model),
            (int) ($usage['prompt_tokens'] ?? 0), (int) ($usage['completion_tokens'] ?? 0));
    }

    /** The JSON object in a reply, even when it comes wrapped in a code fence. */
    public static function decode(string $text, string $who = 'The AI'): array
    {
        $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text)));
        if (preg_match('/\{.*\}/s', $text, $m)) {
            $text = $m[0];
        }
        $data = json_decode($text, true);

        return is_array($data) ? $data : throw new RuntimeException($who.' did not send back a report in the expected shape.');
    }
}
