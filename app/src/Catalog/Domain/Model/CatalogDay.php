<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

/**
 * Calendar day of the catalog. Opening dates and times are in Moscow time, so "today" is the Moscow date whatever
 * the language of the page or the time zone of the visitor and the database; the day changes at 00:00 Moscow time.
 */
final class CatalogDay
{
    public const string TIME_ZONE = 'Europe/Moscow';

    /**
     * The Moscow date of the moment as a date value: midnight in UTC, comparable with opening dates from the database.
     */
    public static function date(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return self::fromDate($moment->setTimezone(new \DateTimeZone(self::TIME_ZONE))->format('Y-m-d'));
    }

    /**
     * A date value of the Y-m-d string: midnight in UTC.
     */
    public static function fromDate(string $date): \DateTimeImmutable
    {
        $value = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));

        if (false === $value) {
            throw new \InvalidArgumentException(\sprintf('Date "%s" must have the format Y-m-d.', $date));
        }

        return $value;
    }

    /**
     * Moment the current Moscow day started.
     */
    public static function start(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->setTimezone(new \DateTimeZone(self::TIME_ZONE))->setTime(0, 0);
    }

    /**
     * Moment the next Moscow day starts.
     */
    public static function nextStart(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return self::start($now)->modify('+1 day');
    }

    /**
     * Whole days from one date value to another; negative when $to is earlier.
     */
    public static function daysBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) self::fromDate($from->format('Y-m-d'))->diff(self::fromDate($to->format('Y-m-d')))->format('%r%a');
    }
}
