<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Feed;

use App\ContentCollection\Application\Ai\AiSettings;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\Model\SectionReason;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads the feeds of the sections "news" and "leagues" (T-166, document analyst, 2.1):
 * - one request per feed per run, even when both sections need it: the result is kept until the run changes;
 * - at least 2 s between requests to one host, each request bounded by the time left of the run (Р4);
 * - a feed that was not read is reported in its result, the other feeds are read;
 * - only records published within 14 days before the run are kept (and records without an address or a time,
 *   which the section reports as invalid).
 * With CONTENT_SOURCES_STUB_URL (stand only) the feeds are read from the stub by their constant paths.
 */
final class FeedReader implements ResetInterface
{
    public const int WINDOW_DAYS = 14;
    public const int HOST_PAUSE_SECONDS = 2;
    public const int REQUEST_TIMEOUT = 30;

    private ?int $runId = null;

    /** @var array<string, FeedReadResult> feed => result of the current run */
    private array $results = [];

    /** @var array<string, float> host => end of the last request, Unix seconds */
    private array $lastRequests = [];

    public function __construct(
        private readonly FeedFetcher $fetcher,
        private readonly SteamRssParser $steamParser,
        private readonly TelegramPageParser $telegramParser,
        private readonly ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.content_collection')]
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<SourceFeed> $feeds
     *
     * @return list<FeedReadResult> in the order of the feeds
     */
    public function read(SectionContext $context, AiSettings $settings, array $feeds): array
    {
        if ($context->runId !== $this->runId) {
            $this->reset();
            $this->runId = $context->runId;
        }

        $results = [];

        foreach ($feeds as $feed) {
            $results[] = $this->results[$feed->value] ??= $this->readFeed($context, $settings, $feed);
        }

        return $results;
    }

    /**
     * @param list<SourceFeed> $feeds
     */
    public function readBatch(SectionContext $context, AiSettings $settings, array $feeds): FeedBatch
    {
        return FeedBatch::of($this->read($context, $settings, $feeds));
    }

    public function reset(): void
    {
        $this->runId = null;
        $this->results = [];
        $this->lastRequests = [];
    }

    private function readFeed(SectionContext $context, AiSettings $settings, SourceFeed $feed): FeedReadResult
    {
        $url = null === $settings->sourcesStubUrl ? $feed->url() : $settings->sourcesStubUrl.$feed->stubPath();

        $host = strtolower((string) parse_url($url, \PHP_URL_HOST));

        try {
            $this->waitForHost($host);
            $secondsLeft = $context->deadline->getTimestamp() - $this->clock->now()->getTimestamp();

            if ($secondsLeft <= 0) {
                throw new FeedSourceException('The time budget of the run is over.', SectionReason::timeBudget());
            }

            try {
                $body = $this->fetcher->fetch($url, (float) min(self::REQUEST_TIMEOUT, $secondsLeft));
            } finally {
                $this->lastRequests[$host] = $this->moment();
            }

            $records = null === $feed->steamAppId() ? $this->telegramParser->parse($feed, $body) : $this->steamParser->parse($feed, $body);
        } catch (FeedSourceException $exception) {
            $this->logger->warning('Content collection run {run}: feed {feed} was not read: {reason}. {detail}', [
                'run' => $context->runId,
                'feed' => $feed->value,
                'reason' => $exception->failure->code,
                'detail' => $exception->getMessage(),
            ]);

            return FeedReadResult::failed($feed, $exception->failure, $exception->getMessage());
        }

        $windowStart = $this->clock->now()->sub(new \DateInterval(\sprintf('P%dD', self::WINDOW_DAYS)));

        return FeedReadResult::read($feed, array_values(array_filter(
            $records,
            static fn (FeedRecord $record): bool => null === $record->publishedAt || $record->publishedAt >= $windowStart,
        )));
    }

    private function waitForHost(string $host): void
    {
        $last = $this->lastRequests[$host] ?? null;
        $passed = null === $last ? null : $this->moment() - $last;

        if (null !== $passed && $passed < self::HOST_PAUSE_SECONDS) {
            $this->clock->sleep(self::HOST_PAUSE_SECONDS - $passed);
        }
    }

    private function moment(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }
}
