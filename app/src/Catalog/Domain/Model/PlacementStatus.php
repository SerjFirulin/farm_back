<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

enum PlacementStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
