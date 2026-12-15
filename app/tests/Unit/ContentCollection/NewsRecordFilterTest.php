<?php

declare(strict_types=1);

namespace App\Tests\Unit\ContentCollection;

use App\ContentCollection\Application\Feed\FeedRecord;
use App\ContentCollection\Application\Feed\SourceFeed;
use App\News\Application\ContentCollection\NewsRecordFilter;
use PHPUnit\Framework\TestCase;

/**
 * Selection of news records by the code before the AI service (T-166, document analyst, 3.1).
 */
final class NewsRecordFilterTest extends TestCase
{
    public function testStopListIgnoresCaseAndTelegramWordsApplyOnlyToTelegram(): void
    {
        self::assertTrue(NewsRecordFilter::isStopListed(self::record(SourceFeed::PathOfExile2, 'Path of Exile 2 TWITCH drops are back')));
        self::assertTrue(NewsRecordFilter::isStopListed(self::record(SourceFeed::CounterStrike2, 'Major Q&A with the teams')));
        self::assertTrue(NewsRecordFilter::isStopListed(self::record(SourceFeed::Lineage2, 'Технические работы на серверах окончены, спасибо за ожидание')));
        self::assertFalse(NewsRecordFilter::isStopListed(self::record(SourceFeed::Lineage2, 'Обновление Shinemaker: 17 декабря с 06:00 до 10:00 технические работы')));
        self::assertFalse(NewsRecordFilter::isStopListed(self::record(SourceFeed::LastEpoch, 'Season 4 завершена')), 'Telegram words only for Telegram.');
    }

    public function testTextShorterThan120CharactersIsTooShort(): void
    {
        self::assertTrue(NewsRecordFilter::isTooShort(self::record(SourceFeed::CounterStrike2, 'Update', str_repeat('a', 119))));
        self::assertFalse(NewsRecordFilter::isTooShort(self::record(SourceFeed::CounterStrike2, 'Update', str_repeat('я', 120))));
    }

    public function testLeaguesFirstThenPatchesThenTheRestOldestFirst(): void
    {
        $records = [
            self::record(SourceFeed::CounterStrike2, 'Major results', time: '2026-12-10'),
            self::record(SourceFeed::CounterStrike2, 'Counter-Strike 2 Update', time: '2026-12-12'),
            self::record(SourceFeed::Diablo4, 'Season 17 — What You Need to Know', time: '2026-12-14'),
            self::record(SourceFeed::LastEpoch, 'Patch 1.3.2 notes', time: '2026-12-11'),
            self::record(SourceFeed::PathOfExile2, 'Path of Exile 2 0.4.0 is here', time: '2026-12-13'),
            self::record(SourceFeed::PathOfExile2, 'Developer interview', time: '2026-12-09'),
        ];

        self::assertSame(
            ['Path of Exile 2 0.4.0 is here', 'Season 17 — What You Need to Know', 'Patch 1.3.2 notes', 'Counter-Strike 2 Update', 'Developer interview', 'Major results'],
            array_map(static fn (FeedRecord $record): ?string => $record->title, NewsRecordFilter::order($records)),
        );
    }

    private static function record(SourceFeed $feed, string $title, ?string $text = null, string $time = '2026-12-14'): FeedRecord
    {
        return new FeedRecord($feed, $feed->recordUrl('1'), $title, new \DateTimeImmutable($time.'T09:00:00+00:00'), $text ?? str_repeat('Text. ', 30), false);
    }
}
