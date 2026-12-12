<?php

declare(strict_types=1);

namespace App\Like\Infrastructure\Doctrine;

use App\Catalog\Application\Public\ServerLikesLookup;
use App\Like\Domain\Model\ServerLike;
use App\Like\Domain\ServerLikeRepository;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineServerLikeRepository implements ServerLikeRepository, ServerLikesLookup
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function add(ServerLike $like): void
    {
        $this->writer->save(
            $like,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('already_liked', 'You have already liked this server.', $exception),
        );
    }

    public function likedServerIds(int $userId, array $serverIds): array
    {
        if ([] === $serverIds) {
            return [];
        }

        $ids = $this->entityManager->getConnection()->executeQuery(
            'SELECT server_id FROM server_likes WHERE user_id = :user AND server_id IN (:servers)',
            ['user' => $userId, 'servers' => $serverIds],
            ['servers' => ArrayParameterType::INTEGER],
        )->fetchFirstColumn();

        return array_map(static function (mixed $id): int {
            if (\is_int($id) || (\is_string($id) && ctype_digit($id))) {
                return (int) $id;
            }

            throw new \LogicException('Expected integer server ids.');
        }, $ids);
    }
}
