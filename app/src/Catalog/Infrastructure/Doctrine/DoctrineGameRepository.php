<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Doctrine;

use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineGameRepository implements GameRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function save(Game $game): void
    {
        $this->writer->save(
            $game,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('game_slug_taken', 'Game with this slug already exists.', $exception),
        );
    }

    public function remove(Game $game): void
    {
        $this->writer->remove(
            $game,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('game_in_use', 'Game still has templates, servers or groups.', $exception),
        );
    }

    public function findById(int $id): ?Game
    {
        return $this->entityManager->find(Game::class, $id);
    }

    public function findBySlug(string $slug): ?Game
    {
        return $this->entityManager->getRepository(Game::class)->findOneBy(['slug' => $slug]);
    }

    public function paginate(PageRequest $request, ?string $search): Page
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('g', 'l')
            ->from(Game::class, 'g')
            ->leftJoin('g.logo', 'l')
            ->orderBy('g.position', 'ASC')
            ->addOrderBy('g.id', 'ASC');

        if (null !== $search) {
            $queryBuilder->andWhere('LOWER(g.slug) LIKE :search')->setParameter('search', '%'.addcslashes(mb_strtolower($search), '%_\\').'%');
        }

        return QueryPaginator::paginate($queryBuilder, Game::class, $request);
    }
}
