<?php

declare(strict_types=1);

namespace App\News\Application\Import;

use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\News\Application\NewsCacheTags;
use App\News\Domain\Model\News;
use App\News\Domain\Model\NewsStatus;
use App\News\Domain\NewsRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Transaction\TransactionManager;
use Psr\Clock\ClockInterface;

/**
 * Loads checked records as published news. A record is found by its import key: news created in other ways is never read or changed.
 */
final readonly class NewsImporter
{
    public function __construct(
        private NewsRepository $news,
        private GameRepository $games,
        private TransactionManager $transactions,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<NewsImportEntry> $entries
     * @param bool                  $update  overwrite the data of news loaded earlier; otherwise they are skipped
     * @param bool                  $dryRun  count what would be done and write nothing
     */
    public function import(array $entries, bool $update, bool $dryRun): NewsImportResult
    {
        $games = [];
        $errors = [];

        foreach ($entries as $index => $entry) {
            if (null === $entry->gameSlug) {
                continue;
            }

            if (!\array_key_exists($entry->gameSlug, $games)) {
                $games[$entry->gameSlug] = $this->games->findBySlug($entry->gameSlug);
            }

            if (null === $games[$entry->gameSlug]) {
                $errors[] = \sprintf('Record %d (%s): Game "%s" is not in the catalog.', $index + 1, $entry->key, $entry->gameSlug);
            }
        }

        if ([] !== $errors) {
            return new NewsImportResult(0, 0, 0, $errors);
        }

        $operation = function () use ($entries, $update, $dryRun, $games): NewsImportResult {
            $created = 0;
            $updated = 0;
            $skipped = 0;
            $now = $this->clock->now();

            foreach ($entries as $entry) {
                $game = null === $entry->gameSlug ? null : $games[$entry->gameSlug];
                $existing = $this->news->findByImportKey($entry->key);

                if (null === $existing) {
                    ++$created;

                    if (!$dryRun) {
                        $this->create($entry, $game, $now);
                    }

                    continue;
                }

                if (!$update || $existing->hasData($entry->content, $entry->seo, $entry->publishedAt, $game, $entry->sourceUrl)) {
                    ++$skipped;

                    continue;
                }

                ++$updated;

                if (!$dryRun) {
                    $existing->update($entry->content, $entry->seo, $existing->status(), $entry->publishedAt, $existing->likesCount(), $game, $entry->sourceUrl, $now);
                    $this->news->save($existing);
                }
            }

            return new NewsImportResult($created, $updated, $skipped, []);
        };

        if ($dryRun) {
            return $operation();
        }

        $result = $this->transactions->transactional($operation);

        if ($result->created > 0 || $result->updated > 0) {
            $this->cache->invalidateTags([NewsCacheTags::NEWS]);
        }

        return $result;
    }

    private function create(NewsImportEntry $entry, ?Game $game, \DateTimeImmutable $now): void
    {
        $news = new News($entry->content, $entry->seo, NewsStatus::Published, $entry->publishedAt, 0, $game, $entry->sourceUrl, $now);
        $news->markImported($entry->key);
        $this->news->save($news);
    }
}
