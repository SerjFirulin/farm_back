<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Doctrine;

use App\Catalog\Domain\Model\Server;
use App\Catalog\Domain\ServerRepository;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineServerRepository implements ServerRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function save(Server $server): void
    {
        $this->writer->save($server);
    }

    public function findById(int $id): ?Server
    {
        return $this->entityManager->find(Server::class, $id);
    }

    public function incrementLikes(Server $server): int
    {
        $likes = $this->entityManager->getConnection()->executeQuery(
            'UPDATE servers SET likes_count = likes_count + 1 WHERE id = :id RETURNING likes_count',
            ['id' => $server->id()],
        )->fetchOne();

        if (!\is_int($likes) && !(\is_string($likes) && ctype_digit($likes))) {
            throw new \LogicException(\sprintf('Server "%d" does not exist.', $server->id()));
        }

        return (int) $likes;
    }

    public function paginate(PageRequest $request, ?int $gameId, ?string $search): Page
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('s', 'l')
            ->from(Server::class, 's')
            ->leftJoin('s.logo', 'l')
            ->orderBy('s.id', 'DESC');

        if (null !== $gameId) {
            $queryBuilder->andWhere('IDENTITY(s.game) = :gameId')->setParameter('gameId', $gameId);
        }

        if (null !== $search) {
            $queryBuilder
                ->andWhere('LOWER(s.profile.name) LIKE :search')
                ->setParameter('search', '%'.addcslashes(mb_strtolower($search), '%_\\').'%');
        }

        return QueryPaginator::paginate($queryBuilder, Server::class, $request);
    }
}
