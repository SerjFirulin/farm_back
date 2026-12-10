<?php

declare(strict_types=1);

namespace App\News\Domain\Model;

enum NewsStatus: string
{
    case Draft = 'draft';

    /** Shown on the site from published_at on. */
    case Published = 'published';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
