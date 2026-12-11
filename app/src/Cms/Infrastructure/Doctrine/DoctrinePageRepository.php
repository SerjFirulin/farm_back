<?php

declare(strict_types=1);

namespace App\Cms\Infrastructure\Doctrine;

use App\Cms\Domain\Model\Page;
use App\Cms\Domain\Model\PageStatus;
use App\Cms\Domain\PageRepository;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page as ResultPage;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrinePageRepository implements PageRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function save(Page $page): void
    {
        $this->writer->save(
            $page,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('page_slug_taken', 'Page with this slug already exists.', $exception),
        );
    }

    public function remove(Page $page): void
    {
        $this->writer->remove($page);
    }

    public function findById(int $id): ?Page
    {
        return $this->entityManager->find(Page::class, $id);
    }

    public function findPublishedBySlug(string $slug): ?Page
    {
        return $this->entityManager->getRepository(Page::class)->findOneBy(['slug' => $slug, 'status' => PageStatus::Published]);
    }

    public function allPublished(): array
    {
        return $this->entityManager->getRepository(Page::class)->findBy(['status' => PageStatus::Published], ['slug' => 'ASC']);
    }

    public function paginate(PageRequest $request, ?PageStatus $status): ResultPage
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Page::class, 'p')
            ->orderBy('p.id', 'DESC');

        if (null !== $status) {
            $queryBuilder->andWhere('p.status = :status')->setParameter('status', $status->value);
        }

        return QueryPaginator::paginate($queryBuilder, Page::class, $request);
    }
}
