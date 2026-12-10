<?php

declare(strict_types=1);

namespace App\Seo\Infrastructure\Doctrine;

use App\Seo\Domain\Model\SeoEntry;
use App\Seo\Domain\Model\SeoPageType;
use App\Seo\Domain\SeoEntryRepository;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineSeoEntryRepository implements SeoEntryRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function save(SeoEntry $entry): void
    {
        $this->writer->save($entry);
    }

    public function remove(SeoEntry $entry): void
    {
        $this->writer->remove($entry);
    }

    public function findById(int $id): ?SeoEntry
    {
        return $this->entityManager->find(SeoEntry::class, $id);
    }

    public function findByPageKey(string $pageKey): ?SeoEntry
    {
        return $this->entityManager->getRepository(SeoEntry::class)->findOneBy(['pageKey' => $pageKey]);
    }

    public function paginate(PageRequest $request, ?SeoPageType $pageType): Page
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('e', 'g', 'i')
            ->from(SeoEntry::class, 'e')
            ->leftJoin('e.game', 'g')
            ->leftJoin('e.ogImage', 'i')
            ->orderBy('e.pageKey', 'ASC');

        if (null !== $pageType) {
            $queryBuilder->andWhere('e.pageType = :pageType')->setParameter('pageType', $pageType->value);
        }

        return QueryPaginator::paginate($queryBuilder, SeoEntry::class, $request);
    }
}
