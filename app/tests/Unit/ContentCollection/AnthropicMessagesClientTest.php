<?php

declare(strict_types=1);

namespace App\Tests\Unit\ContentCollection;

use App\ContentCollection\Application\Ai\AiExchange;
use App\ContentCollection\Application\Ai\AiPrompt;
use App\ContentCollection\Application\Ai\AiSettings;
use App\ContentCollection\Domain\Model\AiCallResult;
use App\ContentCollection\Infrastructure\Ai\AnthropicMessagesClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Claude Messages API over the HTTP client, on answers of a replaced client: no request leaves the test (T-166, contract, 5.1, 5.4).
 */
final class AnthropicMessagesClientTest extends TestCase
{
    public const string KEY = 'sk-ant-test-0123456789-SECRET';

    public function testRequestHasOnlyTheFieldsOfTheContractAndTheKeyOnlyInTheHeader(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options];

            return self::message('{"verdict": "skip"}');
        });

        $exchange = (new AnthropicMessagesClient($client))->send(self::settings('http://ai-stub:8080'), new AiPrompt('Rules.', "task: news\nsource_url: https://t.me/Lineage2Russia/1"), 55.0);

        self::assertSame([AiCallResult::Answered, '{"verdict": "skip"}', 200, 4000, 180], [$exchange->result, $exchange->text, $exchange->httpStatus, $exchange->inputTokens, $exchange->outputTokens]);
        self::assertCount(1, $requests);
        [$method, $url, $options] = $requests[0];
        self::assertSame(['POST', 'http://ai-stub:8080/v1/messages'], [$method, $url]);
        self::assertSame(0, $options['max_redirects']);
        self::assertEqualsWithDelta(55.0, $options['max_duration'], 0.001);

        self::assertIsArray($options['headers']);
        self::assertIsString($options['body']);
        $headers = '';

        foreach ($options['headers'] as $header) {
            self::assertIsString($header);
            $headers .= $header."\n";
        }
        self::assertStringContainsString('x-api-key: '.self::KEY, $headers);
        self::assertStringContainsString('anthropic-version: 2023-06-01', $headers);
        self::assertStringContainsString('Content-Type: application/json', $headers);

        $body = json_decode($options['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([
            'model' => 'claude-haiku-5-5',
            'max_tokens' => 4000,
            'system' => 'Rules.',
            'messages' => [['role' => 'user', 'content' => "task: news\nsource_url: https://t.me/Lineage2Russia/1"]],
        ], $body, 'No tools, no streaming, no other fields.');
        self::assertStringNotContainsString(self::KEY, $options['body']);
    }

    public function testTextBlocksAreJoined(): void
    {
        $answer = json_encode(['content' => [['type' => 'text', 'text' => '{"a":'], ['type' => 'thinking', 'thinking' => 'x'], ['type' => 'text', 'text' => ' 1}']], 'stop_reason' => 'end_turn'], \JSON_THROW_ON_ERROR);

        $exchange = self::send(new MockResponse($answer, ['http_code' => 200]));

        self::assertSame([AiCallResult::Answered, '{"a": 1}'], [$exchange->result, $exchange->text]);
    }

    /**
     * @return iterable<string, array{MockResponse, AiCallResult, ?int}>
     */
    public static function answers(): iterable
    {
        yield 'cut by max_tokens' => [self::message('{"verdict": "pub', 'max_tokens'), AiCallResult::Truncated, null];
        yield 'refusal' => [self::message('', 'refusal'), AiCallResult::Refused, null];
        yield 'another stop reason' => [self::message('text', 'tool_use'), AiCallResult::Malformed, null];
        yield 'no text' => [self::message('   '), AiCallResult::Malformed, null];
        yield 'not a message' => [new MockResponse('<html>', ['http_code' => 200]), AiCallResult::Malformed, null];
        yield '401' => [self::error(401, 'authentication_error', 'invalid x-api-key'), AiCallResult::AuthFailed, null];
        yield '403' => [self::error(403, 'permission_error', 'not allowed'), AiCallResult::AuthFailed, null];
        yield '402' => [self::error(402, 'payment_required', 'pay'), AiCallResult::Billing, null];
        yield 'billing error' => [self::error(400, 'billing_error', 'spend limit'), AiCallResult::Billing, null];
        yield 'credit balance' => [self::error(400, 'invalid_request_error', 'Your credit balance is too low to access the Anthropic API.'), AiCallResult::Billing, null];
        yield '404' => [self::error(404, 'not_found_error', 'model: claude-haiku-5-5'), AiCallResult::ModelUnavailable, null];
        yield '400' => [self::error(400, 'invalid_request_error', 'prompt is too long'), AiCallResult::Rejected, null];
        yield '413' => [self::error(413, 'request_too_large', 'too large'), AiCallResult::Rejected, null];
        yield '429 with retry-after' => [self::error(429, 'rate_limit_error', 'slow down', ['retry-after' => '12']), AiCallResult::Unavailable, 12];
        yield '500' => [self::error(500, 'api_error', 'internal'), AiCallResult::Unavailable, null];
        yield '529' => [self::error(529, 'overloaded_error', 'overloaded'), AiCallResult::Unavailable, null];
        yield '302' => [new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'https://example.test/']]), AiCallResult::Unavailable, null];
        yield 'larger than 256 KB' => [self::message(str_repeat('a', 300 * 1024)), AiCallResult::Unavailable, null];
    }

    #[DataProvider('answers')]
    public function testAnswersOfTheService(MockResponse $response, AiCallResult $expected, ?int $retryAfter): void
    {
        $exchange = self::send($response);

        self::assertSame([$expected, $retryAfter], [$exchange->result, $exchange->retryAfter]);

        if (AiCallResult::Answered !== $expected) {
            self::assertIsString($exchange->detail);
        }
    }

    public function testErrorDetailHasTheCodeAndTheMessage(): void
    {
        $exchange = self::send(self::error(529, 'overloaded_error', 'Overloaded'));

        self::assertSame('AI service answered HTTP 529 (overloaded_error): Overloaded', $exchange->detail);
    }

    public function testTheKeyEchoedByTheServiceOrTheNetworkLayerIsMasked(): void
    {
        $echoed = self::send(self::error(401, 'authentication_error', 'invalid x-api-key: '.self::KEY));
        self::assertSame('AI service answered HTTP 401 (authentication_error): invalid x-api-key: ***', $echoed->detail);

        $failed = self::send(new MockResponse([new TransportException('Connection reset while sending x-api-key '.self::KEY)]));
        self::assertSame(AiCallResult::Unavailable, $failed->result);
        self::assertIsString($failed->detail);
        self::assertStringNotContainsString(self::KEY, $failed->detail);
        self::assertStringContainsString('***', $failed->detail);
    }

    public function testTimeoutIsUnavailable(): void
    {
        $exchange = self::send(new MockResponse([new TransportException('Idle timeout reached for "https://api.anthropic.com/v1/messages".')]));

        self::assertSame([AiCallResult::Unavailable, null], [$exchange->result, $exchange->httpStatus]);
    }

    private static function send(MockResponse $response): AiExchange
    {
        return (new AnthropicMessagesClient(new MockHttpClient($response)))->send(self::settings(), new AiPrompt('Rules.', 'task: news'), 60.0);
    }

    private static function settings(string $baseUrl = AiSettings::DEFAULT_BASE_URL): AiSettings
    {
        return new AiSettings(self::KEY, AiSettings::DEFAULT_MODEL, $baseUrl, 4000, 8, 30, 5, 3, null, []);
    }

    private static function message(string $text, string $stopReason = 'end_turn'): MockResponse
    {
        return new MockResponse(json_encode([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason,
            'usage' => ['input_tokens' => 4000, 'output_tokens' => 180],
        ], \JSON_THROW_ON_ERROR), ['http_code' => 200, 'response_headers' => ['content-type' => 'application/json']]);
    }

    /**
     * @param array<string, string> $headers
     */
    private static function error(int $status, string $type, string $message, array $headers = []): MockResponse
    {
        return new MockResponse(
            json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => $message]], \JSON_THROW_ON_ERROR),
            ['http_code' => $status, 'response_headers' => $headers + ['content-type' => 'application/json']],
        );
    }
}
