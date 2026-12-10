<?php

declare(strict_types=1);

namespace App\Shared\Application\Cache;

/**
 * Settings of the value being computed for the cache.
 */
interface CacheEntry
{
    public function tag(string ...$tags): void;

    public function expiresAfter(int $seconds): void;
}
