<?php

declare(strict_types=1);

namespace App\News\Infrastructure\Doctrine;

use App\Catalog\Domain\Model\Game;
use App\News\Application\Source\NewsSource;
use App\News\Application\Source\NewsSourceQueries;
use App\News\Domain\Model\News;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineNewsSourceQueries implements NewsSourceQueries
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function withSourceUrl(?Game $game = null): array
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('n', 'g')
            ->from(News::class, 'n')
            ->leftJoin('n.game', 'g')
            ->where('n.sourceUrl IS NOT NULL')
            ->orderBy('n.id', 'ASC');

        if (null !== $game) {
            $queryBuilder->andWhere('n.game = :game')->setParameter('game', $game);
        }

        /** @var list<News> $news */
        $news = $queryBuilder->getQuery()->getResult();

        return array_map(static fn (News $item): NewsSource => new NewsSource(
            $item->id(),
            $item->sourceUrl() ?? throw new \LogicException('The query selects only news with a source URL.'),
            $item->game()?->slug(),
            $item->status(),
            $item->publishedAt(),
        ), $news);
    }
}
