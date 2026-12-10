<?php

declare(strict_types=1);

namespace App\Shared\Application\Cache;

/**
 * Read-through cache with tag invalidation. Exceptions thrown by $compute are not cached.
 */
interface Cache
{
    /**
     * @template T
     *
     * @param callable(CacheEntry): T $compute
     *
     * @return T
     */
    public function get(string $key, callable $compute): mixed;

    /**
     * @param list<string> $tags
     */
    public function invalidateTags(array $tags): void;

    /**
     * Removes every cached entry of this cache.
     */
    public function clear(): void;
}
