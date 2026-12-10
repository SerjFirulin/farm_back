<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

final class CatalogCacheTags
{
    /** Any game list or game lookup by slug. */
    public const string GAMES = 'catalog.games';

    /** Everything shown on one game page: catalog, server lists, filters. */
    public static function game(int $gameId): string
    {
        return 'catalog.game.'.$gameId;
    }
}
