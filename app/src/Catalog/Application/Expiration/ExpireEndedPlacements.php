<?php

declare(strict_types=1);

namespace App\Catalog\Application\Expiration;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Domain\PlacementRepository;
use App\Shared\Application\Cache\Cache;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Disables placements whose term has ended and clears the catalog cache of the affected games.
 * Other placements of the same server are not touched; disabled placements stay in the history.
 */
final readonly class ExpireEndedPlacements
{
    public function __construct(
        private PlacementRepository $placements,
        private Cache $cache,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire(param: 'app.placement_expiration_batch_size')]
        private int $batchSize,
    ) {
    }

    /**
     * @return int number of disabled placements
     */
    public function run(): int
    {
        $now = $this->clock->now();
        $total = 0;

        do {
            $batch = $this->placements->disableEnded($now, $this->batchSize);
            $total += $batch->disabled;

            if ([] !== $batch->gameIds) {
                $this->cache->invalidateTags(array_map(CatalogCacheTags::game(...), $batch->gameIds));
            }
        } while ($batch->disabled === $this->batchSize);

        if ($total > 0) {
            $this->logger->info('Disabled ended placements.', ['count' => $total]);
        }

        return $total;
    }
}
