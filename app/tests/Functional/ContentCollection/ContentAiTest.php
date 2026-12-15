<?php

declare(strict_types=1);

namespace App\Tests\Functional\ContentCollection;

use App\ContentCollection\Application\Ai\AiOutcome;
use App\ContentCollection\Application\Ai\AiPrompt;
use App\ContentCollection\Application\Ai\AiSettings;
use App\ContentCollection\Application\Ai\ContentAi;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\AiCallRepository;
use App\ContentCollection\Domain\CollectionRunRepository;
use App\ContentCollection\Domain\Model\AiCallResult;
use App\ContentCollection\Infrastructure\Ai\AnthropicMessagesClient;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Requests of the sections to the AI service: limits per run and per day, the time of the run, one retry,
 * stop after an error of the service, and no key in the log or the records (T-166, К3.1, К3.3, К4.2).
 * The service is a replaced HTTP client: no request leaves the test.
 */
final class ContentAiTest extends ContentCollectionTestCase
{
    private const string KEY = 'sk-ant-test-0123456789-SECRET';
    private const int RUN = 41;

    /** @var list<MockResponse> answers of the service, in the order of requests */
    private array $answers = [];

    /** @var list<array<mixed>> options of the requests sent */
    private array $sent = [];

    private TestHandler $log;

    public function testAnswerIsReturnedAndTheRequestIsCounted(): void
    {
        $this->answers = [self::message('{"verdict": "skip"}')];

        $outcome = $this->ask();

        self::assertTrue($outcome->isAnswer());
        self::assertSame([AiCallResult::Answered, '{"verdict": "skip"}'], [$outcome->exchange?->result, $outcome->exchange?->text]);
        self::assertSame([['news', 'https://t.me/Lineage2Russia/1', 'answered', false, 200, 4000, 180]], $this->calls());
        self::assertSame(1, $this->ai()->callsToday());
        self::assertEqualsWithDelta(60.0, $this->sent[0]['max_duration'], 0.001, 'At most 60 s per request.');
    }

    public function testRejectedKeyStopsRequestsOfTheRunForBothSections(): void
    {
        $this->answers = [self::error(401, 'authentication_error', 'invalid x-api-key')];

        $first = $this->ask();
        $second = $this->ask('leagues');

        self::assertTrue($first->isServiceFailure());
        self::assertSame(['ai_auth_failed', 'ИИ-сервис не принял ключ', 'ai_auth_failed'], [$first->failure?->code, $first->failure?->text, $first->itemReason?->code]);
        self::assertSame('AI service answered HTTP 401 (authentication_error): invalid x-api-key', $first->detail);
        self::assertSame(['ai_not_called', 'Не отправлена в ИИ-сервис: обращения в этом запуске прекращены после ошибки сервиса'], [$second->itemReason?->code, $second->itemReason?->text]);
        self::assertCount(1, $this->sent);

        $stop = $this->ai()->stopOfRun($this->context(self::RUN));
        self::assertSame(['ai_auth_failed', 'AI service answered HTTP 401 to a request of the section "news"; no more requests in this run.'], [$stop?->failure?->code, $stop?->detail], 'Without a record of the run the explanation comes from the request itself.');
        self::assertNull($this->ai()->stopOfRun($this->context(self::RUN + 1)));

        $nextRun = $this->ai()->obstacle($this->context(self::RUN + 1), $this->settings());
        self::assertNull($nextRun, 'The next run asks again.');
    }

    public function testNoMoneyAndUnknownModelStopRequests(): void
    {
        $this->answers = [self::error(400, 'invalid_request_error', 'Your credit balance is too low to access the Anthropic API.')];
        self::assertSame('ai_billing', $this->ask()->failure?->code);

        $this->answers = [self::error(404, 'not_found_error', 'model: claude-haiku-5-5')];
        self::assertSame('ai_model_unavailable', $this->ask(run: self::RUN + 1)->failure?->code);

        self::assertSame('ai_not_called', $this->ask(run: self::RUN + 1)->itemReason?->code);
        self::assertCount(2, $this->sent);
    }

    public function testOverloadedTwiceIsUnavailableAfterOneRetryAndStopsRequests(): void
    {
        $this->answers = [self::error(429, 'rate_limit_error', 'slow down', ['retry-after' => '12']), self::error(529, 'overloaded_error', 'Overloaded')];
        $started = $this->clock->now();

        $outcome = $this->ask();

        self::assertSame(['ai_unavailable', 'ИИ-сервис недоступен или перегружен: обращения в этом запуске прекращены, записи будут рассмотрены в следующий запуск'], [$outcome->failure?->code, $outcome->failure?->text]);
        self::assertSame(12, $this->clock->now()->getTimestamp() - $started->getTimestamp(), 'The retry waits as the service asked.');
        self::assertSame([['news', 'https://t.me/Lineage2Russia/1', 'unavailable', false, 429, null, null], ['news', 'https://t.me/Lineage2Russia/1', 'unavailable', true, 529, null, null]], $this->calls());
        self::assertSame('ai_not_called', $this->ask()->itemReason?->code);
        self::assertCount(2, $this->sent, 'Both requests count, no third one.');
    }

    public function testRetryAfterAnOutageWaitsFiveSecondsAndAtMostThirty(): void
    {
        $this->answers = [self::error(500, 'api_error', 'internal'), self::message('{}')];
        $started = $this->clock->now();
        self::assertTrue($this->ask()->isAnswer());
        self::assertSame(5, $this->clock->now()->getTimestamp() - $started->getTimestamp());

        $this->answers = [self::error(429, 'rate_limit_error', 'slow down', ['retry-after' => '600']), self::message('{}')];
        $started = $this->clock->now();
        self::assertTrue($this->ask(run: self::RUN + 1)->isAnswer());
        self::assertSame(30, $this->clock->now()->getTimestamp() - $started->getTimestamp());
    }

    public function testAnswersAboutTheRecordDoNotStopRequests(): void
    {
        $this->answers = [self::error(400, 'invalid_request_error', 'prompt is too long'), self::message('', 'refusal'), self::message('{"cut', 'max_tokens')];

        $rejected = $this->ask();
        $refused = $this->ask();
        $truncated = $this->ask();

        self::assertSame([AiCallResult::Rejected, AiCallResult::Refused, AiCallResult::Truncated], [$rejected->exchange?->result, $refused->exchange?->result, $truncated->exchange?->result]);
        self::assertCount(3, $this->sent);
    }

    public function testLimitPerRunAndPerMoscowDay(): void
    {
        $this->answers = [self::message('{}'), self::message('{}')];
        $settings = $this->settings(callsPerRun: 2, callsPerDay: 3);

        self::assertTrue($this->ask(settings: $settings)->isAnswer());
        self::assertTrue($this->ask(settings: $settings)->isAnswer());
        self::assertSame(['ai_run_limit', 'Лимит обращений к ИИ за запуск (2) исчерпан, запись будет рассмотрена в следующий запуск'], [
            $this->ask(settings: $settings)->itemReason?->code, $this->ask(settings: $settings)->itemReason?->text,
        ]);

        $this->answers = [self::message('{}')];
        self::assertTrue($this->ask(run: self::RUN + 1, settings: $settings)->isAnswer());
        self::assertSame(['ai_daily_limit', 'Лимит обращений к ИИ за сутки (3) исчерпан, запись будет рассмотрена в следующие сутки'], [
            $this->ask(run: self::RUN + 1, settings: $settings)->itemReason?->code, $this->ask(run: self::RUN + 1, settings: $settings)->itemReason?->text,
        ]);
        self::assertCount(3, $this->sent);

        // 09:00 UTC is 12:00 Moscow time; the Moscow day starts at 21:00 UTC.
        $this->clock->modify('2026-12-15 20:59:59+00:00');
        self::assertSame(3, $this->ai()->callsToday());
        $this->clock->modify('2026-12-15 21:00:00+00:00');
        self::assertSame(0, $this->ai()->callsToday());
    }

    public function testDryRunCountsWhatItWouldSendButSendsNothing(): void
    {
        $settings = $this->settings(callsPerRun: 2);
        $dry = new SectionContext(true, $this->clock->now()->modify('+10 minutes'), self::RUN);

        self::assertNull($this->ai()->obstacle($dry, $settings, 1));
        self::assertSame('ai_run_limit', $this->ai()->obstacle($dry, $settings, 2)?->code);

        $this->expectException(\LogicException::class);
        $this->ai()->ask($dry, $settings, 'news', null, new AiPrompt('Rules.', 'task: news'));
    }

    public function testNoRequestWithLessThanNinetySecondsOfTheRunLeft(): void
    {
        $context = new SectionContext(false, $this->clock->now()->modify('+89 seconds'), self::RUN);

        $outcome = $this->ai()->ask($context, $this->settings(), 'news', null, new AiPrompt('Rules.', 'task: news'));

        self::assertSame(['time_budget', 'Не хватило времени запуска, запись будет рассмотрена в следующий запуск'], [$outcome->itemReason?->code, $outcome->itemReason?->text]);
        self::assertCount(0, $this->sent);
    }

    public function testRetryThatDoesNotFitIntoTheRunIsNotSent(): void
    {
        $this->answers = [self::error(529, 'overloaded_error', 'Overloaded', ['retry-after' => '20'])];
        $context = new SectionContext(false, $this->clock->now()->modify('+100 seconds'), self::RUN);

        $outcome = $this->ai()->ask($context, $this->settings(), 'news', null, new AiPrompt('Rules.', 'task: news'));

        self::assertSame('time_budget', $outcome->itemReason?->code);
        self::assertCount(1, $this->sent);
        self::assertEqualsWithDelta(60.0, $this->sent[0]['max_duration'], 0.001);
    }

    public function testTheKeyIsNeitherInTheLogNorInTheRecordsNorInTheOutcome(): void
    {
        $this->answers = [self::error(401, 'authentication_error', 'invalid x-api-key '.self::KEY)];

        $outcome = $this->ask();

        self::assertSame('AI service answered HTTP 401 (authentication_error): invalid x-api-key ***', $outcome->detail);
        self::assertNotEmpty($this->log->getRecords());

        foreach ($this->log->getRecords() as $record) {
            self::assertStringNotContainsString(self::KEY, $record->message.json_encode($record->context, \JSON_THROW_ON_ERROR));
        }

        self::assertStringContainsString('AI request of section {section}', $this->log->getRecords()[0]->message);
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM content_collection_ai_calls c WHERE c::text LIKE ?', ['%'.self::KEY.'%']));
        self::assertStringNotContainsString(self::KEY, print_r($outcome, true));
    }

    private function ask(string $section = 'news', int $run = self::RUN, ?AiSettings $settings = null): AiOutcome
    {
        return $this->ai()->ask(
            new SectionContext(false, $this->clock->now()->modify('+10 minutes'), $run),
            $settings ?? $this->settings(),
            $section,
            'https://t.me/Lineage2Russia/1',
            new AiPrompt('Rules.', "task: news\nsource_url: https://t.me/Lineage2Russia/1"),
        );
    }

    private function ai(): ContentAi
    {
        $this->log ??= new TestHandler();
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->sent[] = $options;

            return array_shift($this->answers) ?? throw new \LogicException('No answer of the service is prepared.');
        });

        return new ContentAi(
            new AnthropicMessagesClient($http),
            static::getContainer()->get(AiCallRepository::class),
            static::getContainer()->get(CollectionRunRepository::class),
            $this->clock,
            new Logger('content_collection', [$this->log]),
        );
    }

    private function context(int $run): SectionContext
    {
        return new SectionContext(false, $this->clock->now()->modify('+10 minutes'), $run);
    }

    private function settings(int $callsPerRun = 8, int $callsPerDay = 30): AiSettings
    {
        return new AiSettings(self::KEY, AiSettings::DEFAULT_MODEL, AiSettings::DEFAULT_BASE_URL, 4000, $callsPerRun, $callsPerDay, 5, 3, null, []);
    }

    /**
     * @return list<list<mixed>>
     */
    private function calls(): array
    {
        return $this->connection()->fetchAllNumeric('SELECT section, source_url, result, stops_calls, http_status, input_tokens, output_tokens FROM content_collection_ai_calls ORDER BY id');
    }

    private static function message(string $text, string $stopReason = 'end_turn'): MockResponse
    {
        return new MockResponse(json_encode([
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason,
            'usage' => ['input_tokens' => 4000, 'output_tokens' => 180],
        ], \JSON_THROW_ON_ERROR), ['http_code' => 200]);
    }

    /**
     * @param array<string, string> $headers
     */
    private static function error(int $status, string $type, string $message, array $headers = []): MockResponse
    {
        return new MockResponse(json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => $message]], \JSON_THROW_ON_ERROR), ['http_code' => $status, 'response_headers' => $headers]);
    }
}
