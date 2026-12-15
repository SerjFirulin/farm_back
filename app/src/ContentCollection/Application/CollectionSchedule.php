<?php

declare(strict_types=1);

namespace App\ContentCollection\Application;

/**
 * Collection runs at 00:00, 06:00, 12:00 and 18:00 Moscow time (decision of the lead in T-165).
 * Moscow has no daylight saving time (UTC+3), so a fixed 6-hour period from a Moscow midnight gives exactly these
 * hours in any timezone of PHP and without the cron expression package.
 */
final class CollectionSchedule
{
    public const string TIMEZONE = 'Europe/Moscow';

    /** @var list<string> */
    public const array TIMES = ['00:00', '06:00', '12:00', '18:00'];

    public const string PERIOD = '6 hours';

    private const int PERIOD_SECONDS = 6 * 3600;

    private const string FIRST_RUN = '2026-01-01 00:00:00';

    public static function firstRun(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::FIRST_RUN, new \DateTimeZone(self::TIMEZONE));
    }

    /**
     * The nearest scheduled time strictly after the given one, in UTC.
     */
    public static function nextRunAfter(\DateTimeImmutable $time): \DateTimeImmutable
    {
        $first = self::firstRun()->getTimestamp();
        $passed = (int) floor(($time->getTimestamp() - $first) / self::PERIOD_SECONDS);

        return (new \DateTimeImmutable('@'.($first + ($passed + 1) * self::PERIOD_SECONDS)))->setTimezone(new \DateTimeZone('UTC'));
    }
}
