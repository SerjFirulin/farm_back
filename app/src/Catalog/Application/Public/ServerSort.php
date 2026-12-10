<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

enum ServerSort: string
{
    case CreatedAt = 'created_at';
    case OpeningDate = 'opening_date';
    case LikesCount = 'likes_count';
    case Online = 'online';
    case Name = 'name';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $sort): string => $sort->value, self::cases());
    }
}
