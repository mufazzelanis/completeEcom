<?php

namespace App\Services\AiBlog;

use App\Models\AiBlogRun;
use App\Models\AiBlogTopic;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Asks Claude, ChatGPT or Gemini for a JSON answer that matches a schema, and logs what it cost.
 *
 * Plain HTTP (Laravel's client) instead of the vendors' PHP SDKs on purpose: deploys here are
 * `git pull` without `composer install`, so a new Composer package would break the live site.
 * Both APIs are called exactly as their docs describe, and tests fake them with Http::fake().
 */
class AiClient
{
    public function __construct(
        public readonly string $provider,
        public readonly string $model,
        private readonly string $key,
    ) {
    }

    /** Client for the configured provider: the writing model, or the cheap one ($light). */
    public static function make(bool $light = false): self
    {
        $key = Settings::apiKey();
        if ($key === '') {
            throw new AiBlogException('No API key saved. Add one in AI Blog → Settings.');
        }

        return new self(Settings::provider(), $light ? Settings::lightModel() : Settings::model(), $key);
    }

    /**
     * @return array the decoded JSON object
     * @throws AiBlogException
     */
    public function json(string $system, string $prompt, array $schema, int $maxTokens, string $purpose, ?AiBlogTopic $topic = null, string $effort = 'medium'): array
    {
        $started = microtime(true);
        $run = ['ai_blog_topic_id' => $topic?->id, 'purpose' => $purpose, 'provider' => $this->provider, 'model' => $this->model];

        try {
            [$text, $in, $out, $model] = match ($this->provider) {
                'openai' => $this->openai($system, $prompt, $schema, $maxTokens),
                'gemini' => $this->gemini($system, $prompt, $schema, $maxTokens),
                default  => $this->anthropic($system, $prompt, $schema, $maxTokens, $effort),
            };

            [$pIn, $pOut] = Settings::prices($this->provider, $model);
            AiBlogRun::create($run + [
                'model' => $model, 'input_tokens' => $in, 'output_tokens' => $out,
                'cost_usd' => round(($in * $pIn + $out * $pOut) / 1_000_000, 5),
                'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            ]);

            // JSON mode answers are bare JSON, but a ```json fence now and then costs nothing to strip
            $data = json_decode(preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/i', '', $text), true);
            if (!is_array($data)) {
                throw new AiBlogException('The AI answer was not valid JSON.');
            }

            return $data;
        } catch (AiBlogException $e) {
            if (!AiBlogRun::where($run)->where('created_at', '>=', now()->subSeconds(2))->exists()) {
                AiBlogRun::create($run + ['ok' => false, 'error' => $e->getMessage(), 'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);
            }
            throw $e;
        }
    }

    /** Claude Messages API with structured output (output_config.format). */
    private function anthropic(string $system, string $prompt, array $schema, int $maxTokens, string $effort): array
    {
        $body = [
            'model'         => $this->model,
            'max_tokens'    => $maxTokens,
            'system'        => $system,
            'messages'      => [['role' => 'user', 'content' => $prompt]],
            'output_config' => ['effort' => $effort, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
        ];
        $headers = ['x-api-key' => $this->key, 'anthropic-version' => '2026-10-21'];
        // Opus/Sonnet: if a safety check declines, the API retries on a fallback model in the same call
        if ($this->model !== 'claude-haiku-5-5') {
            $body['fallbacks'] = 'default';
            $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
        }

        $res = $this->send('https://api.anthropic.com/v1/messages', $headers, $body);
        $stop = $res['stop_reason'] ?? null;
        if ($stop === 'refusal') {
            throw new AiBlogException('The AI declined to write this topic. Try rewording it.');
        }
        if ($stop === 'max_tokens') {
            throw new AiBlogException('The article was cut off (too long). Lower "Article length" in Settings.');
        }
        $text = collect($res['content'] ?? [])->where('type', 'text')->pluck('text')->implode('');

        return [$text, (int) ($res['usage']['input_tokens'] ?? 0) + (int) ($res['usage']['cache_read_input_tokens'] ?? 0) + (int) ($res['usage']['cache_creation_input_tokens'] ?? 0),
            (int) ($res['usage']['output_tokens'] ?? 0), (string) ($res['model'] ?? $this->model)];
    }

    /** OpenAI Chat Completions with a strict JSON schema response format. */
    private function openai(string $system, string $prompt, array $schema, int $maxTokens): array
    {
        $res = $this->send('https://api.openai.com/v1/chat/completions', ['Authorization' => 'Bearer ' . $this->key], [
            'model'    => $this->model,
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $prompt]],
            'max_completion_tokens' => $maxTokens,
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'answer', 'strict' => true, 'schema' => $schema]],
        ]);
        $choice = $res['choices'][0] ?? [];
        if (!empty($choice['message']['refusal'])) {
            throw new AiBlogException('The AI declined to write this topic. Try rewording it.');
        }
        if (($choice['finish_reason'] ?? null) === 'length') {
            throw new AiBlogException('The article was cut off (too long). Lower "Article length" in Settings.');
        }

        return [(string) ($choice['message']['content'] ?? ''), (int) ($res['usage']['prompt_tokens'] ?? 0),
            (int) ($res['usage']['completion_tokens'] ?? 0), (string) ($res['model'] ?? $this->model)];
    }

    /**
     * Gemini generateContent (Google AI Studio key) with a JSON schema for the answer.
     * generateContent is the API Google still fully supports next to its newer Interactions API.
     */
    private function gemini(string $system, string $prompt, array $schema, int $maxTokens): array
    {
        $model = preg_replace('#^models/#', '', $this->model); // accept the "models/…" form the docs print
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';
        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents'          => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig'  => [
                'responseMimeType'   => 'application/json',
                'responseJsonSchema' => $schema,
                // Gemini's "thinking" is counted inside this limit, so leave it room on top of the
                // answer itself (billed only for what is actually used); 65,536 is the models' ceiling
                'maxOutputTokens'    => min(65536, max(8192, $maxTokens * 3)),
            ],
        ];
        $headers = ['x-goog-api-key' => $this->key];

        try {
            $res = $this->send($url, $headers, $body);
        } catch (AiBlogException $e) {
            // a model/API version that doesn't know responseJsonSchema: same request in the REST
            // form Google's newer docs show (generationConfig.responseFormat)
            if (!preg_match('/responseJsonSchema|Unknown name|Invalid JSON payload/i', $e->getMessage())) {
                throw $e;
            }
            unset($body['generationConfig']['responseMimeType'], $body['generationConfig']['responseJsonSchema']);
            $body['generationConfig']['responseFormat'] = ['text' => ['mimeType' => 'APPLICATION_JSON', 'schema' => $schema]];
            $res = $this->send($url, $headers, $body);
        }

        if (!empty($res['promptFeedback']['blockReason'])) {
            throw new AiBlogException('The AI declined to write this topic (' . $res['promptFeedback']['blockReason'] . '). Try rewording it.');
        }
        $candidate = $res['candidates'][0] ?? [];
        $finish = (string) ($candidate['finishReason'] ?? '');
        if ($finish === 'MAX_TOKENS') {
            throw new AiBlogException('The article was cut off (too long). Lower "Article length" in Settings.');
        }
        if (in_array($finish, ['SAFETY', 'RECITATION', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'LANGUAGE'], true)) {
            throw new AiBlogException('The AI declined to write this topic (' . $finish . '). Try rewording it.');
        }
        // thought summaries (if any) are marked thought: true — only the answer counts
        $text = collect($candidate['content']['parts'] ?? [])->reject(fn ($p) => !empty($p['thought']))->pluck('text')->implode('');
        $usage = $res['usageMetadata'] ?? [];

        return [$text, (int) ($usage['promptTokenCount'] ?? 0),
            // thinking tokens are billed at the output price
            (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0),
            (string) ($res['modelVersion'] ?? $model)];
    }

    private function send(string $url, array $headers, array $body): array
    {
        try {
            $response = Http::withHeaders($headers)->acceptJson()->asJson()
                ->connectTimeout(20)->timeout(600)
                // overloaded / rate limited / network blip → try again a little later
                ->retry(3, 8000, fn ($e) => $e instanceof ConnectionException
                    || in_array(optional($e->response ?? null)->status(), [408, 409, 429, 500, 502, 503, 504, 529], true), throw: false)
                ->post($url, $body);
        } catch (ConnectionException $e) {
            throw new AiBlogException('Could not reach the AI service: ' . $e->getMessage());
        }

        if ($response->failed()) {
            $msg = $response->json('error.message') ?? $response->json('error') ?? $response->body();
            $msg = is_string($msg) ? $msg : json_encode($msg);
            // Gemini answers a bad key with 400 (not 401), and an unknown model with 404
            if (preg_match('/API key not valid|API_KEY_INVALID|API key expired/i', $msg)) {
                throw new AiBlogException('The API key was rejected — check it in AI Blog → Settings.');
            }
            if ($this->provider === 'gemini' && $response->status() === 404) {
                throw new AiBlogException('Gemini doesn\'t know the model "' . $this->model . '" — pick another in AI Blog → Settings (Google renames models now and then).');
            }
            if ($this->provider === 'gemini' && $response->status() === 429) {
                throw new AiBlogException('Gemini limit reached (a free key allows only a few requests a minute/day). It will try again later — or turn on billing for the key in Google AI Studio.');
            }
            throw new AiBlogException(match ($response->status()) {
                401, 403 => 'The API key was rejected — check it in AI Blog → Settings.',
                402      => 'The AI account has no credit left — add credit on the provider\'s billing page.',
                429      => 'The AI service is busy or the account hit its rate/spend limit. It will try again later.',
                default  => 'AI service error (' . $response->status() . '): ' . mb_strimwidth((string) $msg, 0, 300, '…'),
            });
        }

        return (array) $response->json();
    }
}
