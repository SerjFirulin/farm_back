<?php

declare(strict_types=1);

namespace App\News\Infrastructure\Doctrine;

use App\Catalog\Domain\Model\Game;
use App\News\Domain\Model\News;
use App\News\Domain\Model\NewsStatus;
use App\News\Domain\NewsRepository;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineNewsRepository implements NewsRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function save(News $news): void
    {
        $this->writer->save($news);
    }

    public function remove(News $news): void
    {
        $this->writer->remove($news);
    }

    public function findById(int $id): ?News
    {
        return $this->entityManager->find(News::class, $id);
    }

    public function findByImportKey(string $importKey): ?News
    {
        return $this->entityManager->getRepository(News::class)->findOneBy(['importKey' => $importKey]);
    }

    public function findRecentOfGame(Game $game, \DateTimeImmutable $since, int $limit): array
    {
        /** @var list<News> $news */
        $news = $this->entityManager->createQueryBuilder()
            ->select('n')
            ->from(News::class, 'n')
            ->where('n.game = :game')
            ->andWhere('n.publishedAt >= :since OR (n.publishedAt IS NULL AND n.createdAt >= :since)')
            ->orderBy('n.id', 'DESC')
            ->setParameter('game', $game)
            ->setParameter('since', $since, Types::DATETIME_IMMUTABLE)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $news;
    }

    public function paginate(PageRequest $request, ?NewsStatus $status): Page
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('n', 'i')
            ->from(News::class, 'n')
            ->leftJoin('n.image', 'i')
            ->orderBy('n.id', 'DESC');

        if (null !== $status) {
            $queryBuilder->andWhere('n.status = :status')->setParameter('status', $status->value);
        }

        return QueryPaginator::paginate($queryBuilder, News::class, $request);
    }

    public function incrementLikes(News $news): int
    {
        $likes = $this->entityManager->getConnection()->executeQuery(
            'UPDATE news SET likes_count = likes_count + 1 WHERE id = :id RETURNING likes_count',
            ['id' => $news->id()],
        )->fetchOne();

        if (!\is_int($likes) && !(\is_string($likes) && ctype_digit($likes))) {
            throw new \LogicException(\sprintf('News "%d" does not exist.', $news->id()));
        }

        return (int) $likes;
    }
}
