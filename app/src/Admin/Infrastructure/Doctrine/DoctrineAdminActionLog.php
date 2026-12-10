<?php

declare(strict_types=1);

namespace App\Admin\Infrastructure\Doctrine;

use App\Admin\Domain\AdminActionLog;
use App\Admin\Domain\Model\AdminActionLogEntry;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineAdminActionLog implements AdminActionLog
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Inserted directly, so recording never flushes other pending changes of the request.
     */
    public function record(int $adminId, string $method, string $path, int $statusCode, \DateTimeImmutable $at): void
    {
        $this->entityManager->getConnection()->insert(
            'admin_action_log',
            [
                'admin_id' => $adminId,
                'method' => $method,
                'path' => mb_substr($path, 0, 255),
                'status_code' => $statusCode,
                'created_at' => $at,
            ],
            ['created_at' => Types::DATETIME_IMMUTABLE],
        );
    }

    public function paginate(PageRequest $request, ?int $adminId): Page
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('e', 'a')
            ->from(AdminActionLogEntry::class, 'e')
            ->leftJoin('e.admin', 'a')
            ->orderBy('e.id', 'DESC');

        if (null !== $adminId) {
            $queryBuilder->andWhere('a.id = :adminId')->setParameter('adminId', $adminId);
        }

        return QueryPaginator::paginate($queryBuilder, AdminActionLogEntry::class, $request);
    }
}
