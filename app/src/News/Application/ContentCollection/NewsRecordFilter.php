<?php

declare(strict_types=1);

namespace App\News\Application\ContentCollection;

use App\ContentCollection\Application\Feed\FeedRecord;
use App\ContentCollection\Application\Feed\SourceFeed;

/**
 * Selection of source records by the code, before and without the AI service (T-166, document analyst, 3.1):
 * the stop list of titles, the minimal length and the order "leagues → patches → the rest".
 */
final class NewsRecordFilter
{
    public const int MIN_TEXT_LENGTH = 120;

    /** Not news (CONTENT-RULES 3.3 and the Telegram posts of 15.12): found in the title, case-insensitive. */
    public const array STOP_WORDS = [
        'Twitch Drops', 'Mystery Box', 'Refer a Friend', 'Login Issues Resolved', 'Concurrent Players', 'Bundle', 'Merch',
        'Discord Quest', 'Q&A', 'Ask Us', 'Розыгрыш', 'Конкурс', 'Опрос', 'С Днём Рождения', 'С днем рождения', 'Поздравля',
        'Работы на серверах',
    ];

    /** Only for Telegram: "работы окончены" is no news, an announcement of maintenance with a date is. */
    public const array TELEGRAM_STOP_WORDS = ['окончены', 'завершена'];

    private const string LEAGUE_SIGNS = '/Season|League|Now Live|is Live|What You Need to Know|Full Release|(?<![\d.])\d+\.\d+\.0(?![\d.])/iu';
    private const string PATCH_SIGNS = '/Patch|Update|(?<![\d.])\d+\.\d+(?:\.\d+)?(?![\d.])/iu';

    public static function isStopListed(FeedRecord $record): bool
    {
        $title = mb_strtolower($record->title ?? '');
        $words = SourceFeed::Lineage2 === $record->feed ? [...self::STOP_WORDS, ...self::TELEGRAM_STOP_WORDS] : self::STOP_WORDS;

        foreach ($words as $word) {
            if (str_contains($title, mb_strtolower($word))) {
                return true;
            }
        }

        return false;
    }

    public static function isTooShort(FeedRecord $record): bool
    {
        return mb_strlen($record->text) < self::MIN_TEXT_LENGTH;
    }

    /**
     * Records with signs of a league in the title first, then patches, then the rest; within a group the oldest first,
     * so that nothing leaves the window of 14 days while it waits. Records without a time go last in their group.
     *
     * @param list<FeedRecord> $records
     *
     * @return list<FeedRecord>
     */
    public static function order(array $records): array
    {
        $keyed = [];

        foreach ($records as $index => $record) {
            $keyed[] = [self::group($record), $record->publishedAt?->getTimestamp() ?? \PHP_INT_MAX, $index, $record];
        }

        usort($keyed, static fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

        return array_map(static fn (array $item): FeedRecord => $item[3], $keyed);
    }

    private static function group(FeedRecord $record): int
    {
        $title = $record->title ?? '';

        return match (true) {
            1 === preg_match(self::LEAGUE_SIGNS, $title) => 0,
            1 === preg_match(self::PATCH_SIGNS, $title) => 1,
            default => 2,
        };
    }
}
