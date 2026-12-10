<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Doctrine;

use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\ServerGroupRepository;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineServerGroupRepository implements ServerGroupRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function save(ServerGroup $group): void
    {
        $this->writer->save(
            $group,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('group_code_taken', 'Group with this code already exists for the game.', $exception),
        );
    }

    public function remove(ServerGroup $group): void
    {
        $this->writer->remove(
            $group,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('group_has_placements', 'Group has placements; placement history cannot be deleted.', $exception),
        );
    }

    public function findById(int $id): ?ServerGroup
    {
        return $this->entityManager->find(ServerGroup::class, $id);
    }

    public function paginate(PageRequest $request, ?int $gameId): Page
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('g')
            ->from(ServerGroup::class, 'g')
            ->orderBy('g.position', 'ASC')
            ->addOrderBy('g.id', 'ASC');

        if (null !== $gameId) {
            $queryBuilder->andWhere('IDENTITY(g.game) = :gameId')->setParameter('gameId', $gameId);
        }

        return QueryPaginator::paginate($queryBuilder, ServerGroup::class, $request);
    }
}
