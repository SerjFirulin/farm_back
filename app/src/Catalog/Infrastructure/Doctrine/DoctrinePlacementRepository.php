<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Doctrine;

use App\Catalog\Domain\EndedPlacementsBatch;
use App\Catalog\Domain\Model\Placement;
use App\Catalog\Domain\Model\PlacementStatus;
use App\Catalog\Domain\PlacementRepository;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrinePlacementRepository implements PlacementRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function save(Placement $placement): void
    {
        $this->writer->save(
            $placement,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('active_placement_exists', 'Server already has an active placement in this group.', $exception),
        );
    }

    public function findById(int $id): ?Placement
    {
        return $this->entityManager->find(Placement::class, $id);
    }

    public function disableEnded(\DateTimeImmutable $now, int $limit): EndedPlacementsBatch
    {
        $gameIds = $this->entityManager->getConnection()->executeQuery(
            'WITH ended AS (
                SELECT id FROM placements
                WHERE status = :active AND expires_at <= :now
                ORDER BY id
                LIMIT :limit
                FOR UPDATE SKIP LOCKED
            )
            UPDATE placements p
            SET status = :disabled, updated_at = :now
            FROM ended, server_groups g
            WHERE p.id = ended.id AND g.id = p.group_id
            RETURNING g.game_id',
            [
                'active' => PlacementStatus::Active->value,
                'disabled' => PlacementStatus::Disabled->value,
                'now' => $now,
                'limit' => $limit,
            ],
            [
                'now' => Types::DATETIME_IMMUTABLE,
                'limit' => ParameterType::INTEGER,
            ],
        )->fetchFirstColumn();

        $distinctGameIds = [];

        foreach ($gameIds as $gameId) {
            if (!\is_int($gameId) && !(\is_string($gameId) && ctype_digit($gameId))) {
                throw new \LogicException('Expected integer game ids.');
            }

            $distinctGameIds[(int) $gameId] = (int) $gameId;
        }

        return new EndedPlacementsBatch(\count($gameIds), array_values($distinctGameIds));
    }

    public function paginate(PageRequest $request, ?int $serverId, ?int $groupId, ?PlacementStatus $status): Page
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('p', 's', 'g')
            ->from(Placement::class, 'p')
            ->join('p.server', 's')
            ->join('p.group', 'g')
            ->orderBy('p.id', 'DESC');

        if (null !== $serverId) {
            $queryBuilder->andWhere('s.id = :serverId')->setParameter('serverId', $serverId);
        }

        if (null !== $groupId) {
            $queryBuilder->andWhere('g.id = :groupId')->setParameter('groupId', $groupId);
        }

        if (null !== $status) {
            $queryBuilder->andWhere('p.status = :status')->setParameter('status', $status);
        }

        return QueryPaginator::paginate($queryBuilder, Placement::class, $request);
    }
}
