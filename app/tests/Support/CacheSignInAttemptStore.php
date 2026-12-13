<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Security\SignInAttemptStore;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Test replacement of the Redis store: survives kernel reboots between test requests and is cleared in setUp().
 * Not atomic, so it is fit only for one process.
 */
final readonly class CacheSignInAttemptStore implements SignInAttemptStore
{
    public function __construct(
        private CacheItemPoolInterface $cache,
    ) {
    }

    public function change(string $key, \Closure $change, int $ttlSeconds): void
    {
        $item = $this->cache->getItem($this->cacheKey($key));
        $stored = $item->get();
        /** @var list<int> $attempts */
        $attempts = \is_array($stored) ? $stored : [];
        $changed = $change($attempts);

        if (null === $changed) {
            return;
        }

        $this->cache->save($item->set($changed)->expiresAfter($ttlSeconds));
    }

    public function forget(string $key): void
    {
        $this->cache->deleteItem($this->cacheKey($key));
    }

    private function cacheKey(string $key): string
    {
        return 'sign_in_attempts.'.str_replace(':', '.', $key);
    }
}
