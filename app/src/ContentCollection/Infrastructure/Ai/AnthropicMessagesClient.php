<?php

declare(strict_types=1);

namespace App\ContentCollection\Infrastructure\Ai;

use App\ContentCollection\Application\Ai\AiExchange;
use App\ContentCollection\Application\Ai\AiPrompt;
use App\ContentCollection\Application\Ai\AiSettings;
use App\ContentCollection\Application\Ai\AiTextClient;
use App\ContentCollection\Domain\Model\AiCallResult;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Claude Messages API of Anthropic over the HTTP client of the product, without the SDK (decision of the lead in T-166).
 * The request has only model, max_tokens, system and one user message: no tools, no streaming, no redirects.
 * The key goes only into the header "x-api-key"; every text of an error is cleaned of it before it leaves this class.
 */
final readonly class AnthropicMessagesClient implements AiTextClient
{
    public const string API_VERSION = '2023-06-01';

    private const int MAX_ANSWER_BYTES = 256 * 1024;
    private const int MESSAGE_MAX_LENGTH = 300;

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    public function send(AiSettings $settings, AiPrompt $prompt, float $timeoutSeconds): AiExchange
    {
        try {
            $response = $this->httpClient->request('POST', $settings->baseUrl.'/v1/messages', [
                'headers' => [
                    'x-api-key' => $settings->apiKey(),
                    'anthropic-version' => self::API_VERSION,
                    'accept' => 'application/json',
                ],
                'json' => [
                    'model' => $settings->model,
                    'max_tokens' => $settings->maxOutputTokens,
                    'system' => $prompt->system,
                    'messages' => [['role' => 'user', 'content' => $prompt->user]],
                ],
                'max_redirects' => 0,
                'timeout' => $timeoutSeconds,
                'max_duration' => $timeoutSeconds,
            ]);

            $status = $response->getStatusCode();
            $body = $this->body($response);

            if (null === $body) {
                return new AiExchange(AiCallResult::Unavailable, httpStatus: $status, detail: \sprintf('AI service answered HTTP %d with more than %d KB.', $status, self::MAX_ANSWER_BYTES / 1024));
            }

            $exchange = 200 === $status ? $this->answer($status, $body) : $this->error($status, $body, $this->retryAfter($response));
        } catch (ExceptionInterface $exception) {
            $exchange = new AiExchange(AiCallResult::Unavailable, detail: 'AI service request failed: '.$exception->getMessage());
        }

        return new AiExchange(
            $exchange->result,
            $exchange->text,
            $exchange->httpStatus,
            $exchange->inputTokens,
            $exchange->outputTokens,
            $exchange->retryAfter,
            null === $exchange->detail ? null : self::clean($settings->withoutKey($exchange->detail)),
        );
    }

    /**
     * The body, or null when it is larger than allowed.
     *
     * @throws ExceptionInterface
     */
    private function body(ResponseInterface $response): ?string
    {
        $body = '';

        foreach ($this->httpClient->stream($response) as $chunk) {
            $body .= $chunk->getContent();

            if (\strlen($body) > self::MAX_ANSWER_BYTES) {
                $response->cancel();

                return null;
            }
        }

        return $body;
    }

    private function answer(int $status, string $body): AiExchange
    {
        $data = json_decode($body, true);

        if (!\is_array($data) || !\is_array($data['content'] ?? null)) {
            return new AiExchange(AiCallResult::Malformed, httpStatus: $status, detail: 'AI service answered HTTP 200 with a body that is not a message.');
        }

        $usage = \is_array($data['usage'] ?? null) ? $data['usage'] : [];
        $inputTokens = \is_int($usage['input_tokens'] ?? null) ? $usage['input_tokens'] : null;
        $outputTokens = \is_int($usage['output_tokens'] ?? null) ? $usage['output_tokens'] : null;
        $stopReason = \is_string($data['stop_reason'] ?? null) ? $data['stop_reason'] : null;

        $text = '';
        foreach ($data['content'] as $block) {
            if (\is_array($block) && 'text' === ($block['type'] ?? null) && \is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }

        return match (true) {
            'refusal' === $stopReason => new AiExchange(AiCallResult::Refused, null, $status, $inputTokens, $outputTokens, detail: 'AI service refused to answer (stop_reason: refusal).'),
            'max_tokens' === $stopReason => new AiExchange(AiCallResult::Truncated, $text, $status, $inputTokens, $outputTokens, detail: 'AI service stopped at the limit of output tokens (stop_reason: max_tokens).'),
            'end_turn' === $stopReason && '' !== trim($text) => new AiExchange(AiCallResult::Answered, $text, $status, $inputTokens, $outputTokens),
            default => new AiExchange(AiCallResult::Malformed, null, $status, $inputTokens, $outputTokens, detail: \sprintf('AI service answered without text to check (stop_reason: %s).', $stopReason ?? 'none')),
        };
    }

    private function error(int $status, string $body, ?int $retryAfter): AiExchange
    {
        $data = json_decode($body, true);
        $error = \is_array($data) && \is_array($data['error'] ?? null) ? $data['error'] : [];
        $type = \is_string($error['type'] ?? null) ? $error['type'] : null;
        $message = \is_string($error['message'] ?? null) ? $error['message'] : null;

        $detail = \sprintf('AI service answered HTTP %d', $status)
            .(null === $type ? '' : ' ('.$type.')')
            .(null === $message ? '.' : ': '.mb_substr($message, 0, self::MESSAGE_MAX_LENGTH));

        $result = match (true) {
            401 === $status, 403 === $status => AiCallResult::AuthFailed,
            402 === $status, 'billing_error' === $type, 400 === $status && null !== $message && false !== stripos($message, 'credit balance') => AiCallResult::Billing,
            404 === $status => AiCallResult::ModelUnavailable,
            $status >= 400 && $status < 500 && 429 !== $status => AiCallResult::Rejected,
            default => AiCallResult::Unavailable,
        };

        return new AiExchange($result, httpStatus: $status, retryAfter: AiCallResult::Unavailable === $result ? $retryAfter : null, detail: $detail);
    }

    /**
     * @throws ExceptionInterface
     */
    private function retryAfter(ResponseInterface $response): ?int
    {
        $value = $response->getHeaders(false)['retry-after'][0] ?? null;

        return null !== $value && 1 === preg_match('/^\d{1,6}$/D', trim($value)) ? (int) trim($value) : null;
    }

    private static function clean(string $text): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', mb_scrub($text)));
    }
}
