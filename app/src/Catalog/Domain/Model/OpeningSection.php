<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

/**
 * Section of the openings page by the opening date of a server relative to the Moscow date T (T-122), in page order.
 * A server opened 8 or more days ago, or without an opening date, is in no section.
 */
enum OpeningSection: string
{
    /** Opens on T. */
    case Today = 'today';

    /** Opens from T+1 to T+7. */
    case Next7Days = 'next_7_days';

    /** Opens on T+8 or later. */
    case Later = 'later';

    /** Opened from T-7 to T-1. */
    case RecentlyOpened = 'recently_opened';

    public const int DAYS = 7;

    public static function of(\DateTimeImmutable $openingDate, \DateTimeImmutable $today): ?self
    {
        $days = CatalogDay::daysBetween($today, $openingDate);

        return match (true) {
            0 === $days => self::Today,
            $days >= 1 && $days <= self::DAYS => self::Next7Days,
            $days > self::DAYS => self::Later,
            $days >= -self::DAYS => self::RecentlyOpened,
            default => null,
        };
    }

    /**
     * Opened servers go from the latest opening, the others from the nearest one.
     */
    public function isDescending(): bool
    {
        return self::RecentlyOpened === $this;
    }
}
