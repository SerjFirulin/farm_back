<?php

declare(strict_types=1);

namespace App\News\Infrastructure\Doctrine;

use App\Catalog\Domain\Model\Game;
use App\News\Application\Public\PublicNewsQueries;
use App\News\Domain\Model\News;
use App\News\Domain\Model\NewsStatus;
use App\Shared\Domain\LocalizedText;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final readonly class DoctrinePublicNewsQueries implements PublicNewsQueries
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function published(\DateTimeImmutable $now, PageRequest $request, ?Game $game = null): Page
    {
        $queryBuilder = $this->publishedQuery($now)
            ->orderBy('n.publishedAt', 'DESC')
            ->addOrderBy('n.id', 'DESC');

        if (null !== $game) {
            $queryBuilder->andWhere('n.game = :game')->setParameter('game', $game);
        }

        return QueryPaginator::paginate($queryBuilder, News::class, $request);
    }

    public function lastPublishedChange(Game $game, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $last = $this->entityManager->createQueryBuilder()
            ->select('MAX(n.updatedAt)')
            ->from(News::class, 'n')
            ->where('n.status = :published')
            ->andWhere('n.publishedAt <= :now')
            ->andWhere('n.game = :game')
            ->setParameter('published', NewsStatus::Published->value)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->setParameter('game', $game)
            ->getQuery()
            ->getSingleScalarResult();

        return \is_string($last) ? new \DateTimeImmutable($last, $now->getTimezone()) : null;
    }

    public function findPublished(int $id, \DateTimeImmutable $now): ?News
    {
        $news = $this->publishedQuery($now)
            ->andWhere('n.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        return $news instanceof News ? $news : null;
    }

    public function publishedForSitemap(\DateTimeImmutable $now): array
    {
        /** @var list<array{id: int, updatedAt: \DateTimeImmutable, title: LocalizedText, content: LocalizedText}> $rows scalar fields hydrated by their mapped types */
        $rows = $this->publishedQuery($now)
            ->select('n.id', 'n.updatedAt', 'n.content.title AS title', 'n.content.content AS content')
            ->orderBy('n.publishedAt', 'DESC')
            ->addOrderBy('n.id', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return $rows;
    }

    public function nextPublication(\DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $next = $this->entityManager->createQueryBuilder()
            ->select('MIN(n.publishedAt)')
            ->from(News::class, 'n')
            ->where('n.status = :published')
            ->andWhere('n.publishedAt > :now')
            ->setParameter('published', NewsStatus::Published->value)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();

        return \is_string($next) ? new \DateTimeImmutable($next, $now->getTimezone()) : null;
    }

    private function publishedQuery(\DateTimeImmutable $now): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('n', 'i')
            ->from(News::class, 'n')
            ->leftJoin('n.image', 'i')
            ->where('n.status = :published')
            ->andWhere('n.publishedAt <= :now')
            ->setParameter('published', NewsStatus::Published->value)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE);
    }
}
