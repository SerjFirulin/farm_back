<?php

declare(strict_types=1);

namespace App\Like\Application;

use App\Like\Domain\Model\NewsLike;
use App\Like\Domain\NewsLikeRepository;
use App\News\Application\NewsCacheTags;
use App\News\Application\Public\PublicNewsQueries;
use App\News\Domain\NewsRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\Exception\DomainConflict;
use App\User\Domain\UserRepository;
use Psr\Clock\ClockInterface;

/**
 * One like per user and published news; same guarantees as LikeServer.
 */
final readonly class LikeNews
{
    public function __construct(
        private PublicNewsQueries $publicNews,
        private NewsRepository $news,
        private NewsLikeRepository $likes,
        private UserRepository $users,
        private TransactionManager $transactions,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return int the new number of likes shown for the news
     *
     * @throws NotFound       when the news is not published
     * @throws DomainConflict when the user has already liked the news
     */
    public function like(int $userId, int $newsId): int
    {
        $now = $this->clock->now();
        $news = $this->publicNews->findPublished($newsId, $now) ?? throw new NotFound('News', $newsId);
        $user = $this->users->findById($userId) ?? throw new \LogicException(\sprintf('Authenticated user "%d" does not exist.', $userId));

        $likes = $this->transactions->transactional(function () use ($user, $news, $now): int {
            $this->likes->add(new NewsLike($user, $news, $now));

            return $this->news->incrementLikes($news);
        });

        $this->cache->invalidateTags([NewsCacheTags::NEWS]);

        return $likes;
    }
}
