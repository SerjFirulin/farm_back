<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Doctrine;

use App\Catalog\Domain\AttributeTemplateRepository;
use App\Catalog\Domain\Model\AttributeTemplate;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineAttributeTemplateRepository implements AttributeTemplateRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function save(AttributeTemplate $template): void
    {
        $this->writer->save($template);
    }

    public function remove(AttributeTemplate $template): void
    {
        $this->writer->remove(
            $template,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('template_in_use', 'Template is used by servers: their characteristics take labels from it.', $exception),
        );
    }

    public function findById(int $id): ?AttributeTemplate
    {
        return $this->entityManager->find(AttributeTemplate::class, $id);
    }

    public function paginate(PageRequest $request, ?int $gameId): Page
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(AttributeTemplate::class, 't')
            ->orderBy('t.id', 'ASC');

        if (null !== $gameId) {
            $queryBuilder->andWhere('IDENTITY(t.game) = :gameId')->setParameter('gameId', $gameId);
        }

        return QueryPaginator::paginate($queryBuilder, AttributeTemplate::class, $request);
    }
}
