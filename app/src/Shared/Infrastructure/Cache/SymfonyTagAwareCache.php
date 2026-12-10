<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Cache;

use App\Shared\Application\Cache\Cache;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Keys and tags must not contain the PSR-6 reserved characters {}()/\@:.
 */
final readonly class SymfonyTagAwareCache implements Cache
{
    public function __construct(
        #[Target('app.tagged_cache')]
        private TagAwareCacheInterface $pool,
    ) {
    }

    public function get(string $key, callable $compute): mixed
    {
        return $this->pool->get($key, static fn (ItemInterface $item): mixed => $compute(new SymfonyCacheEntry($item)));
    }

    public function invalidateTags(array $tags): void
    {
        $this->pool->invalidateTags($tags);
    }

    public function clear(): void
    {
        if (!$this->pool instanceof CacheItemPoolInterface) {
            throw new \LogicException('The tagged cache pool cannot be cleared.');
        }

        $this->pool->clear();
    }
}
