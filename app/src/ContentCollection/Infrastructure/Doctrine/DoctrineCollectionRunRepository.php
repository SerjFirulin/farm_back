<?php

declare(strict_types=1);

namespace App\ContentCollection\Infrastructure\Doctrine;

use App\ContentCollection\Domain\CollectionRunRepository;
use App\ContentCollection\Domain\Model\CollectionRun;
use App\ContentCollection\Domain\Model\CollectionRunSection;
use App\ContentCollection\Domain\Model\RunStatus;
use App\ContentCollection\Domain\Model\SectionStatus;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineCollectionRunRepository implements CollectionRunRepository
{
    /** Key of the PostgreSQL advisory lock that serializes run starts (any number unique within the application). */
    private const int RUN_START_LOCK = 165_001;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ManagerRegistry $registry,
    ) {
    }

    public function lockRunStarts(): void
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('The run start lock is held until the transaction ends; start a transaction first.');
        }

        $this->entityManager->getConnection()->executeQuery('SELECT pg_advisory_xact_lock(?)', [self::RUN_START_LOCK], [Types::BIGINT]);
    }

    public function findRunning(): ?CollectionRun
    {
        return $this->entityManager->getRepository(CollectionRun::class)->findOneBy(['status' => RunStatus::Running]);
    }

    public function findRunningStartedBefore(\DateTimeImmutable $time): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('r')
            ->from(CollectionRun::class, 'r')
            ->where('r.status = :running')
            ->andWhere('r.startedAt < :time')
            ->setParameter('running', RunStatus::Running->value)
            ->setParameter('time', $time, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }

    public function findById(int $id): ?CollectionRun
    {
        return $this->entityManager->find(CollectionRun::class, $id);
    }

    public function save(CollectionRun $run): void
    {
        $this->entityManager->persist($run);
        $this->entityManager->flush();
    }

    public function reload(CollectionRun $run): CollectionRun
    {
        $id = $run->id();

        if ($this->entityManager->isOpen()) {
            $this->entityManager->clear();
        } else {
            $this->registry->resetManager();
        }

        return $this->findById($id) ?? throw new \LogicException(\sprintf('Run %d disappeared.', $id));
    }

    public function paginate(PageRequest $request, ?RunStatus $status): Page
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('r')
            ->from(CollectionRun::class, 'r')
            ->orderBy('r.startedAt', 'DESC')
            ->addOrderBy('r.id', 'DESC');

        if (null !== $status) {
            $queryBuilder->andWhere('r.status = :status')->setParameter('status', $status->value);
        }

        return QueryPaginator::paginate($queryBuilder, CollectionRun::class, $request);
    }

    public function findLastExecutedSection(string $code): ?CollectionRunSection
    {
        $result = $this->entityManager->createQueryBuilder()
            ->select('s', 'r')
            ->from(CollectionRunSection::class, 's')
            ->join('s.run', 'r')
            ->where('s.code = :code')
            ->andWhere('s.status IN (:executed)')
            ->andWhere('r.status <> :running')
            ->setParameter('code', $code)
            ->setParameter('executed', [SectionStatus::Ok->value, SectionStatus::Skipped->value, SectionStatus::Failed->value])
            ->setParameter('running', RunStatus::Running->value)
            ->orderBy('r.startedAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof CollectionRunSection ? $result : null;
    }

    public function removeFinishedStartedBefore(\DateTimeImmutable $time): int
    {
        return (int) $this->entityManager->getConnection()->executeStatement(
            'DELETE FROM content_collection_runs WHERE started_at < ? AND status <> ?',
            [$time, RunStatus::Running->value],
            [Types::DATETIME_IMMUTABLE, Types::STRING],
        );
    }
}
