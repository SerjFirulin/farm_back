<?php

declare(strict_types=1);

namespace App\News\Application\Import;

use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\News\Application\NewsCacheTags;
use App\News\Application\Source\NewsSourceQueries;
use App\News\Application\Source\SourceUrlKey;
use App\News\Domain\Model\News;
use App\News\Domain\Model\NewsStatus;
use App\News\Domain\NewsRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Transaction\TransactionManager;
use Psr\Clock\ClockInterface;

/**
 * Loads checked records as published news. A record is found by its import key: news created in other ways is never changed.
 *
 * Since T-140 a record whose original (SourceUrlKey) is already linked by another news of any status is never written,
 * and a key taken by a news with another original is reported as a conflict unless --update is given.
 */
final readonly class NewsImporter
{
    public function __construct(
        private NewsRepository $news,
        private NewsSourceQueries $sources,
        private GameRepository $games,
        private TransactionManager $transactions,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<NewsImportEntry> $entries
     * @param bool                  $update  overwrite the data of news loaded earlier; otherwise they are skipped
     * @param bool                  $dryRun  report what would be done and write nothing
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
            return new NewsImportResult([], $errors);
        }

        $operation = function () use ($entries, $update, $dryRun, $games): NewsImportResult {
            $records = [];
            $linked = $this->newsBySource();
            $now = $this->clock->now();

            foreach ($entries as $entry) {
                $game = null === $entry->gameSlug ? null : $games[$entry->gameSlug];
                $records[] = $this->importOne($entry, $game, $linked, $update, $dryRun, $now);
            }

            return new NewsImportResult($records, []);
        };

        if ($dryRun) {
            return $operation();
        }

        $result = $this->transactions->transactional($operation);

        if ($result->count(NewsImportOutcome::Created) > 0 || $result->count(NewsImportOutcome::Updated) > 0) {
            $this->cache->invalidateTags([NewsCacheTags::NEWS]);
        }

        return $result;
    }

    /**
     * @param array<string, list<int>> $linked ids of the news by the key of their original
     */
    private function importOne(NewsImportEntry $entry, ?Game $game, array $linked, bool $update, bool $dryRun, \DateTimeImmutable $now): NewsImportRecord
    {
        $existing = $this->news->findByImportKey($entry->key);
        $sourceKey = null === $entry->sourceUrl ? null : SourceUrlKey::of($entry->sourceUrl);
        $existingId = $existing?->id();
        $sameSource = null === $sourceKey ? [] : ($linked[$sourceKey] ?? []);
        $duplicateOf = null;

        foreach ($sameSource as $id) {
            if ($id !== $existingId) {
                $duplicateOf = $id;

                break;
            }
        }

        if (null !== $duplicateOf) {
            return new NewsImportRecord($entry->key, $entry->sourceUrl, NewsImportOutcome::DuplicateSourceUrl, $duplicateOf);
        }

        if (null === $existing) {
            $createdId = $dryRun ? null : $this->create($entry, $game, $now);

            return new NewsImportRecord($entry->key, $entry->sourceUrl, NewsImportOutcome::Created, $createdId);
        }

        $existingSource = $existing->sourceUrl();
        $existingSourceKey = null === $existingSource ? null : SourceUrlKey::of($existingSource);

        if (!$update && $existingSourceKey !== $sourceKey) {
            return new NewsImportRecord($entry->key, $entry->sourceUrl, NewsImportOutcome::KeyConflict, $existing->id());
        }

        if (!$update || $existing->hasData($entry->content, $entry->seo, $entry->publishedAt, $game, $entry->sourceUrl)) {
            return new NewsImportRecord($entry->key, $entry->sourceUrl, NewsImportOutcome::Skipped, $existing->id());
        }

        if (!$dryRun) {
            $existing->update($entry->content, $entry->seo, $existing->status(), $entry->publishedAt, $existing->likesCount(), $game, $entry->sourceUrl, $now);
            $this->news->save($existing);
        }

        return new NewsImportRecord($entry->key, $entry->sourceUrl, NewsImportOutcome::Updated, $existing->id());
    }

    /**
     * @return array<string, list<int>> ids of the news in ascending order by the key of their original
     */
    private function newsBySource(): array
    {
        $linked = [];

        foreach ($this->sources->withSourceUrl() as $source) {
            $linked[SourceUrlKey::of($source->sourceUrl)][] = $source->id;
        }

        return $linked;
    }

    private function create(NewsImportEntry $entry, ?Game $game, \DateTimeImmutable $now): int
    {
        $news = new News($entry->content, $entry->seo, NewsStatus::Published, $entry->publishedAt, 0, $game, $entry->sourceUrl, $now);
        $news->markImported($entry->key);
        $this->news->save($news);

        return $news->id();
    }
}
