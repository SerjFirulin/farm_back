<?php

declare(strict_types=1);

namespace App\Tests\Unit\ContentCollection;

use App\ContentCollection\Application\Ai\AiSettings;
use App\ContentCollection\Application\Feed\FeedFetcher;
use App\ContentCollection\Application\Feed\FeedReader;
use App\ContentCollection\Application\Feed\FeedSourceException;
use App\ContentCollection\Application\Feed\SourceFeed;
use App\ContentCollection\Application\Feed\SteamRssParser;
use App\ContentCollection\Application\Feed\TelegramPageParser;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\Model\SectionReason;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * Reading of the feeds in a run: one request per feed for both sections, the pause between requests to a host,
 * the window of 14 days, failures of a feed and the stub of the stand (T-166, analyst, 2.1; contract, 7.2).
 */
final class FeedReaderTest extends TestCase implements FeedFetcher
{
    private MockClock $clock;

    /** @var list<array{string, float, string}> url, timeout and the time of the request */
    private array $requests = [];

    /** @var array<string, FeedSourceException> url => failure */
    private array $failures = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-15 09:00:00+00:00');
    }

    public function fetch(string $url, float $timeoutSeconds): string
    {
        $this->requests[] = [$url, $timeoutSeconds, $this->clock->now()->format('H:i:s')];

        if (isset($this->failures[$url])) {
            throw $this->failures[$url];
        }

        if (str_contains($url, 't.me') || str_contains($url, '/telegram/')) {
            return '<div class="tgme_widget_message" data-post="Lineage2Russia/7"><div class="tgme_widget_message_text js-message_text">Пост</div>'
                .'<a class="tgme_widget_message_date"><time datetime="2026-12-14T09:00:00+00:00"></time></a></div>';
        }

        return '<rss><channel>'
            .'<item><title>Fresh</title><guid>https://store.steampowered.com/news/app/1/view/11</guid><pubDate>Wed, 02 Dec 2026 09:00:00 +0000</pubDate><description>Text</description></item>'
            .'<item><title>Old</title><guid>https://store.steampowered.com/news/app/1/view/12</guid><pubDate>Mon, 30 Nov 2026 08:59:59 +0000</pubDate><description>Text</description></item>'
            .'<item><title>Invalid</title><description>Text</description></item>'
            .'</channel></rss>';
    }

    public function testEveryFeedIsRequestedOncePerRunWithAPauseBetweenRequestsToTheHost(): void
    {
        $reader = $this->reader();
        $context = $this->context(1);

        $news = $reader->readBatch($context, self::settings(), [SourceFeed::PathOfExile2, SourceFeed::Diablo4, SourceFeed::LastEpoch, SourceFeed::CounterStrike2, SourceFeed::Lineage2]);
        $leagues = $reader->readBatch($context, self::settings(), [SourceFeed::PathOfExile2, SourceFeed::Diablo4, SourceFeed::LastEpoch]);

        self::assertSame([
            ['https://store.steampowered.com/feeds/news/app/2694490/', '09:00:00'],
            ['https://store.steampowered.com/feeds/news/app/2344520/', '09:00:02'],
            ['https://store.steampowered.com/feeds/news/app/899770/', '09:00:04'],
            ['https://store.steampowered.com/feeds/news/app/730/', '09:00:06'],
            ['https://t.me/s/Lineage2Russia', '09:00:06'],
        ], array_map(static fn (array $request): array => [$request[0], $request[2]], $this->requests), 'One request per feed; 2 s between requests to Steam, none before another host.');
        self::assertSame([false, 9, []], [$news->allFailed, \count($news->records), $news->warnings]);
        self::assertCount(6, $leagues->records, 'The second section takes what the first one read.');

        $reader->readBatch($this->context(2), self::settings(), [SourceFeed::Lineage2]);
        self::assertCount(6, $this->requests, 'The next run reads again.');
    }

    public function testOnlyRecordsOfTheLastFourteenDaysAndInvalidOnesAreKept(): void
    {
        $records = $this->reader()->readBatch($this->context(1), self::settings(), [SourceFeed::CounterStrike2])->records;

        self::assertSame(
            [['Fresh', 'https://store.steampowered.com/news/app/730/view/11'], ['Invalid', null]],
            array_map(static fn ($record): array => [$record->title, $record->sourceUrl], $records),
        );
    }

    public function testFailedFeedIsAWarningAndTheOthersAreRead(): void
    {
        $this->failures['https://t.me/s/Lineage2Russia'] = new FeedSourceException('t.me request failed: timeout after 30 s.', SectionReason::sourceUnavailable());

        $batch = $this->reader()->readBatch($this->context(1), self::settings(), [SourceFeed::CounterStrike2, SourceFeed::Lineage2]);

        self::assertFalse($batch->allFailed);
        self::assertCount(2, $batch->records);
        self::assertSame([[
            'code' => 'feed_failed',
            'text' => 'Лента «Lineage 2 (Telegram)» не прочитана: Источник недоступен: нет ответа или истекло время ожидания',
            'detail' => 't.me request failed: timeout after 30 s.',
        ]], array_map(static fn ($warning): array => $warning->toArray(), $batch->warnings));
    }

    public function testNoFeedReadIsAllFailedAndGarbageIsAnInvalidAnswer(): void
    {
        $reader = new FeedReader(new class implements FeedFetcher {
            public function fetch(string $url, float $timeoutSeconds): string
            {
                return 'not a feed';
            }
        }, new SteamRssParser(), new TelegramPageParser(), $this->clock, new NullLogger());

        $batch = $reader->readBatch($this->context(1), self::settings(), [SourceFeed::PathOfExile2, SourceFeed::Lineage2]);

        self::assertTrue($batch->allFailed);
        self::assertCount(2, $batch->warnings);

        foreach ($batch->warnings as $warning) {
            self::assertStringEndsWith('не прочитана: Источник прислал ответ не в ожидаемом формате', $warning->text);
        }
    }

    public function testStubOfTheStandReplacesEveryFeed(): void
    {
        $settings = new AiSettings('stand-stub-key', AiSettings::DEFAULT_MODEL, 'http://ai-stub:8080', 4000, 8, 30, 5, 3, 'http://feeds-stub:8081', []);

        $this->reader()->readBatch($this->context(1), $settings, [SourceFeed::PathOfExile2, SourceFeed::Diablo4, SourceFeed::LastEpoch, SourceFeed::CounterStrike2, SourceFeed::Lineage2]);

        self::assertSame([
            'http://feeds-stub:8081/steam/2694490.xml',
            'http://feeds-stub:8081/steam/2344520.xml',
            'http://feeds-stub:8081/steam/899770.xml',
            'http://feeds-stub:8081/steam/730.xml',
            'http://feeds-stub:8081/telegram/Lineage2Russia.html',
        ], array_column($this->requests, 0));
    }

    public function testRequestsAreBoundedByTheTimeLeftOfTheRun(): void
    {
        $context = new SectionContext(false, $this->clock->now()->modify('+12 seconds'), 1);

        $batch = $this->reader()->readBatch($context, self::settings(), [SourceFeed::PathOfExile2, SourceFeed::Lineage2]);
        self::assertEqualsWithDelta(12.0, $this->requests[0][1], 0.001);
        self::assertCount(0, $batch->warnings);

        $late = new SectionContext(false, $this->clock->now(), 2);
        $batch = $this->reader()->readBatch($late, self::settings(), [SourceFeed::CounterStrike2]);

        self::assertCount(2, $this->requests, 'No request after the end of the run.');
        self::assertTrue($batch->allFailed);
        self::assertStringContainsString('Не хватило времени запуска', $batch->warnings[0]->text);
    }

    private function reader(): FeedReader
    {
        return new FeedReader($this, new SteamRssParser(), new TelegramPageParser(), $this->clock, new NullLogger());
    }

    private function context(int $run): SectionContext
    {
        return new SectionContext(false, $this->clock->now()->modify('+10 minutes'), $run);
    }

    private static function settings(): AiSettings
    {
        return new AiSettings('sk-ant-test', AiSettings::DEFAULT_MODEL, AiSettings::DEFAULT_BASE_URL, 4000, 8, 30, 5, 3, null, []);
    }
}
