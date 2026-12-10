<?php

declare(strict_types=1);

namespace App\Like\Infrastructure\Doctrine;

use App\Like\Domain\Model\NewsLike;
use App\Like\Domain\NewsLikeRepository;
use App\News\Application\Public\NewsLikesLookup;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineNewsLikeRepository implements NewsLikeRepository, NewsLikesLookup
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function add(NewsLike $like): void
    {
        $this->writer->save(
            $like,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('already_liked', 'You have already liked this news.', $exception),
        );
    }

    public function likedNewsIds(int $userId, array $newsIds): array
    {
        if ([] === $newsIds) {
            return [];
        }

        $ids = $this->entityManager->getConnection()->executeQuery(
            'SELECT news_id FROM news_likes WHERE user_id = :user AND news_id IN (:news)',
            ['user' => $userId, 'news' => $newsIds],
            ['news' => ArrayParameterType::INTEGER],
        )->fetchFirstColumn();

        return array_map(static function (mixed $id): int {
            if (\is_int($id) || (\is_string($id) && ctype_digit($id))) {
                return (int) $id;
            }

            throw new \LogicException('Expected integer news ids.');
        }, $ids);
    }
}
