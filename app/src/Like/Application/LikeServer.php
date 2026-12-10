<?php

declare(strict_types=1);

namespace App\Like\Application;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Application\Public\PublicCatalogQueries;
use App\Catalog\Domain\ServerRepository;
use App\Like\Domain\Model\ServerLike;
use App\Like\Domain\ServerLikeRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\Exception\DomainConflict;
use App\User\Domain\UserRepository;
use Psr\Clock\ClockInterface;

/**
 * One like per user and server. The vote record and the counter increment are committed together;
 * the unique constraint on the vote rejects repeated and concurrent duplicate likes.
 */
final readonly class LikeServer
{
    public function __construct(
        private PublicCatalogQueries $catalog,
        private ServerRepository $servers,
        private ServerLikeRepository $likes,
        private UserRepository $users,
        private TransactionManager $transactions,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return int the new number of likes shown for the server
     *
     * @throws NotFound       when the server is not shown in the catalog
     * @throws DomainConflict when the user has already liked the server
     */
    public function like(int $userId, int $serverId): int
    {
        $now = $this->clock->now();
        $server = $this->catalog->findVisibleServer($serverId, $now) ?? throw new NotFound('Server', $serverId);
        $user = $this->users->findById($userId) ?? throw new \LogicException(\sprintf('Authenticated user "%d" does not exist.', $userId));

        $likes = $this->transactions->transactional(function () use ($user, $server, $now): int {
            $this->likes->add(new ServerLike($user, $server, $now));

            return $this->servers->incrementLikes($server);
        });

        $this->cache->invalidateTags([CatalogCacheTags::game($server->game()->id())]);

        return $likes;
    }
}
