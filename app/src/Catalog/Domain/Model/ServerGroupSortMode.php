<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

/**
 * Order of standard placements in a group. Premium placements always go first, by position.
 */
enum ServerGroupSortMode: string
{
    /** By placement creation date, newest first. */
    case CreatedAt = 'created_at';

    /** By server opening date, earliest first; servers without the date go last. */
    case OpeningDateAsc = 'opening_date_asc';

    /** By server opening date, latest first; servers without the date go last. */
    case OpeningDateDesc = 'opening_date_desc';

    /** By the displayed number of server likes, most liked first. */
    case LikesCountDesc = 'likes_count_desc';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $mode): string => $mode->value, self::cases());
    }
}
