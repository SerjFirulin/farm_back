<?php

declare(strict_types=1);

namespace App\Cms\Infrastructure\Doctrine;

use App\Cms\Domain\ContentBlockRepository;
use App\Cms\Domain\Model\ContentBlock;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final readonly class DoctrineContentBlockRepository implements ContentBlockRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function save(ContentBlock $block): void
    {
        $this->writer->save(
            $block,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('block_code_taken', 'Content block with this code already exists.', $exception),
        );
    }

    public function remove(ContentBlock $block): void
    {
        $this->writer->remove($block);
    }

    public function findById(int $id): ?ContentBlock
    {
        return $this->entityManager->find(ContentBlock::class, $id);
    }

    public function findByCode(string $code): ?ContentBlock
    {
        return $this->entityManager->getRepository(ContentBlock::class)->findOneBy(['code' => $code]);
    }

    public function active(): array
    {
        return $this->ordered()->andWhere('b.active = true')->getQuery()->getResult();
    }

    public function paginate(PageRequest $request): Page
    {
        return QueryPaginator::paginate($this->ordered(), ContentBlock::class, $request);
    }

    private function ordered(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('b', 'i')
            ->from(ContentBlock::class, 'b')
            ->leftJoin('b.image', 'i')
            ->orderBy('b.position', 'ASC')
            ->addOrderBy('b.code', 'ASC');
    }
}
