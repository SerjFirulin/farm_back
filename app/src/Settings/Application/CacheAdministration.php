<?php

declare(strict_types=1);

namespace App\Settings\Application;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Shared\Application\Cache\Cache;

/**
 * Manual cache reset from the administration panel. Changes made through the panel reset the cache themselves.
 */
final readonly class CacheAdministration
{
    public function __construct(
        private Cache $cache,
    ) {
    }

    public function clear(?int $gameId): void
    {
        if (null === $gameId) {
            $this->cache->clear();

            return;
        }

        $this->cache->invalidateTags([CatalogCacheTags::game($gameId)]);
    }
}
