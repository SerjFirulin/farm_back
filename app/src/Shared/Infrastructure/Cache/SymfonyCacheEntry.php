<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Cache;

use App\Shared\Application\Cache\CacheEntry;
use Symfony\Contracts\Cache\ItemInterface;

final readonly class SymfonyCacheEntry implements CacheEntry
{
    public function __construct(
        private ItemInterface $item,
    ) {
    }

    public function tag(string ...$tags): void
    {
        $this->item->tag($tags);
    }

    public function expiresAfter(int $seconds): void
    {
        $this->item->expiresAfter($seconds);
    }
}
