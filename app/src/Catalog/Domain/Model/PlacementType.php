<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

enum PlacementType: string
{
    /** Ordered by creation date, newest first. */
    case Standard = 'standard';

    /** Shown above standard placements, ordered by the position set by the administrator. */
    case Premium = 'premium';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
