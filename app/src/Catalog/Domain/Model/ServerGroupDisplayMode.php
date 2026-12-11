<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

/**
 * How the block of a group is rendered on the game page.
 */
enum ServerGroupDisplayMode: string
{
    /** Compact list of servers (default). */
    case List = 'list';

    /** Card per server with the full description, without empty slots. */
    case Cards = 'cards';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $mode): string => $mode->value, self::cases());
    }
}
