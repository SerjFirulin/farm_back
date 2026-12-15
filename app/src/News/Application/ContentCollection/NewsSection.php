<?php

declare(strict_types=1);

namespace App\News\Application\ContentCollection;

use App\Catalog\Application\ContentCollection\LeagueCardLookup;
use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\ContentCollection\Application\Ai\AiReadiness;
use App\ContentCollection\Application\Ai\AiReasons;
use App\ContentCollection\Application\Ai\AiSettings;
use App\ContentCollection\Application\Ai\AiSettingsProvider;
use App\ContentCollection\Application\Ai\ContentAi;
use App\ContentCollection\Application\Feed\FeedReader;
use App\ContentCollection\Application\Feed\FeedRecord;
use App\ContentCollection\Application\Feed\SourceFeed;
use App\ContentCollection\Application\ProcessedRecords;
use App\ContentCollection\Application\Section\CollectionSection;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\Model\AiCallResult;
use App\ContentCollection\Domain\Model\CollectedItem;
use App\ContentCollection\Domain\Model\EntityRef;
use App\ContentCollection\Domain\Model\ItemOutcome;
use App\ContentCollection\Domain\Model\ItemReason;
use App\ContentCollection\Domain\Model\ProcessedRecord;
use App\ContentCollection\Domain\Model\SectionNotice;
use App\ContentCollection\Domain\Model\SectionResult;
use App\News\Application\NewsCacheTags;
use App\News\Application\Source\NewsSourceQueries;
use App\News\Application\Source\SourceUrlKey;
use App\News\Domain\Model\News;
use App\News\Domain\Model\NewsSeo;
use App\News\Domain\Model\NewsStatus;
use App\News\Domain\NewsRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\Locale;
use Psr\Clock\ClockInterface;

/**
 * Section "Новости" (T-166, document analyst, 3): news of the allowed feeds retold in Russian and English by the AI service
 * and published at once. Without a key or with wrong settings it reads nothing and sends nothing.
 *
 * Records are taken in the order "leagues → patches → the rest", the oldest first, and pass the rules of the code
 * (document analyst, 3.1) before the AI service is asked; the answer passes NewsAnswerCheck before anything is written.
 * Every news is written in its own transaction together with its record in the journal: an error of the AI service later
 * in the run keeps what was published. A dry run never asks the AI service and writes nothing.
 */
final readonly class NewsSection implements CollectionSection
{
    public const string CODE = 'news';

    /** @var list<SourceFeed> */
    public const array FEEDS = [SourceFeed::PathOfExile2, SourceFeed::Diablo4, SourceFeed::LastEpoch, SourceFeed::CounterStrike2, SourceFeed::Lineage2];

    /** Attempts of the AI service per record (document analyst, 2.4): after the second failed one the record is skipped for good. */
    public const int MAX_ATTEMPTS = 2;

    public function __construct(
        private AiSettingsProvider $settings,
        private FeedReader $feeds,
        private ContentAi $ai,
        private ProcessedRecords $journal,
        private NewsRepository $news,
        private NewsSourceQueries $sources,
        private GameRepository $games,
        private LeagueCardLookup $cards,
        private TransactionManager $transactions,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    public function code(): string
    {
        return self::CODE;
    }

    public function name(): string
    {
        return 'Новости';
    }

    public function source(): string
    {
        return 'RSS Steam (PoE 2, Diablo IV, Last Epoch, CS2), t.me/s/Lineage2Russia; пересказ — ИИ-сервис';
    }

    public function position(): int
    {
        return 2;
    }

    public function limitPerRun(): int
    {
        $settings = $this->settings->settings();

        return $settings->isValid() ? $settings->newsPerRun : AiSettings::DEFAULT_NEWS_PER_RUN;
    }

    public function notice(): ?SectionNotice
    {
        return AiReadiness::notice($this->settings->settings());
    }

    public function collect(SectionContext $context): SectionResult
    {
        $settings = $this->settings->settings();
        $blocked = AiReadiness::blockedResult($settings);

        if (null !== $blocked) {
            return $blocked;
        }

        $batch = $this->feeds->readBatch($context, $settings, self::FEEDS);

        if ($batch->allFailed) {
            return SectionResult::failed(AiReasons::allSourcesFailed(), warnings: $batch->warnings);
        }

        $records = NewsRecordFilter::order($batch->records);
        $journal = $this->journal->of(self::CODE, array_values(array_filter(array_map(static fn (FeedRecord $record): ?string => $record->sourceUrl, $records))));
        $state = new NewsRunState($this->linkedSources(), $this->journal->countTodayByGame(self::CODE, ItemOutcome::Added));
        $items = [];
        $known = 0;

        foreach ($records as $record) {
            $entry = null === $record->sourceUrl ? null : ($journal[$record->sourceUrl] ?? null);

            if (null !== $entry && $entry->isFinal()) {
                ++$known;

                continue;
            }

            $items[] = $this->consider($context, $settings, $record, $entry, $state);
        }

        $warnings = $batch->warnings;

        if ($state->invalidAnswers >= 3) {
            $warnings[] = AiReasons::invalidAnswers($state->invalidAnswers);
        }

        if ($state->dailyLimitReached) {
            $warnings[] = AiReasons::dailyLimitReached($settings->callsPerDay);
        }

        $received = $known + \count($items);

        return null === $state->failure
            ? SectionResult::ok($received, $items, $known, $warnings)
            : SectionResult::failed($state->failure, $state->failureDetail, $received, $items, $known, $warnings);
    }

    /**
     * The rules of the code in their order (document analyst, 3.1); the first that applies is the result of the record.
     */
    private function consider(SectionContext $context, AiSettings $settings, FeedRecord $record, ?ProcessedRecord $entry, NewsRunState $state): CollectedItem
    {
        if (null === $record->sourceUrl || null === $record->publishedAt) {
            return $this->item($context, $record, NewsReasons::invalidItem(), attempts: 0, willRetry: false);
        }

        $duplicateOf = $state->linkedSources[SourceUrlKey::of($record->sourceUrl)] ?? null;

        if (null !== $duplicateOf) {
            return $this->settle($context, $record, $entry, NewsReasons::duplicateSourceUrl($duplicateOf), true, EntityRef::news($duplicateOf));
        }

        $game = $this->game($record->feed->gameSlug(), $state);

        if (null === $game || !$game->isActive()) {
            return $this->settle($context, $record, $entry, NewsReasons::gameHidden(), false);
        }

        $reason = match (true) {
            $record->publishedAt > $this->clock->now() => NewsReasons::futureDated(),
            NewsRecordFilter::isStopListed($record) => NewsReasons::notNewsFilter(),
            NewsRecordFilter::isTooShort($record) => NewsReasons::tooShort(),
            ($state->publishedToday[$record->feed->gameSlug()] ?? 0) >= $settings->newsPerGameDay => NewsReasons::limitGameDay($settings->newsPerGameDay),
            !$context->dryRun && $state->published >= $settings->newsPerRun => ItemReason::limit($settings->newsPerRun),
            default => null,
        };

        if (null !== $reason) {
            return $this->settle($context, $record, $entry, $reason, \in_array($reason->code, [NewsReasons::NOT_NEWS_FILTER, NewsReasons::TOO_SHORT], true));
        }

        if ($context->dryRun) {
            return $this->plan($context, $settings, $record, $entry, $state);
        }

        return $this->ask($context, $settings, $record, $game, $entry, $state);
    }

    /**
     * A dry run: what would be sent to the AI service within the limits; nothing is sent and nothing is written.
     */
    private function plan(SectionContext $context, AiSettings $settings, FeedRecord $record, ?ProcessedRecord $entry, NewsRunState $state): CollectedItem
    {
        $obstacle = $this->ai->obstacle($context, $settings, $state->planned);

        if (null !== $obstacle) {
            $state->dailyLimitReached = $state->dailyLimitReached || AiReasons::DAILY_LIMIT === $obstacle->code;

            return $this->item($context, $record, $obstacle, attempts: $entry?->attempts() ?? 0, willRetry: true);
        }

        ++$state->planned;

        return $this->item($context, $record, AiReasons::wouldAsk(), attempts: $entry?->attempts() ?? 0);
    }

    private function ask(SectionContext $context, AiSettings $settings, FeedRecord $record, Game $game, ?ProcessedRecord $entry, NewsRunState $state): CollectedItem
    {
        $sourceUrl = (string) $record->sourceUrl;
        $leagueGame = LeagueCardLookup::hasCard($record->feed->gameSlug());
        $recent = $this->recentNews($game);
        $prompt = NewsPrompt::build($record, $recent, $leagueGame, $leagueGame ? $this->cards->find($record->feed->gameSlug()) : null);

        $outcome = $this->ai->ask($context, $settings, self::CODE, $sourceUrl, $prompt);
        $exchange = $outcome->exchange;

        if (null === $exchange) {
            if (null !== $outcome->failure && null === $state->failure) {
                $state->failure = $outcome->failure;
                $state->failureDetail = $outcome->detail;
            }

            $reason = $outcome->itemReason ?? throw new \LogicException('An outcome without an answer has a reason.');
            $state->dailyLimitReached = $state->dailyLimitReached || AiReasons::DAILY_LIMIT === $reason->code;

            return $this->settle($context, $record, $entry, $reason, false);
        }

        $answer = match ($exchange->result) {
            AiCallResult::Answered => NewsAnswerCheck::check((string) $exchange->text, array_keys($recent), ($record->title ?? '')."\n".$record->text, $leagueGame),
            AiCallResult::Refused => null,
            AiCallResult::Rejected => null,
            default => NewsAnswer::invalid(NewsAnswerCheck::SCHEMA),
        };

        if (null !== $answer?->content) {
            return $this->publish($context, $record, $game, $answer, $state);
        }

        if (null !== $answer?->sameEventNewsId) {
            return $this->answered($context, $record, $answer, NewsReasons::sameEvent($answer->sameEventNewsId), true, EntityRef::news($answer->sameEventNewsId));
        }

        if (null !== $answer?->skipReason) {
            return $this->answered($context, $record, $answer, NewsReasons::aiSkipped($answer->skipReason), true);
        }

        $attempts = ($entry?->attempts() ?? 0) + 1;
        $final = $attempts >= self::MAX_ATTEMPTS;
        $check = $answer?->failedCheck;

        $reason = match (true) {
            null !== $check => AiReasons::invalidAnswer(NewsAnswerCheck::CHECK_TEXTS[$check]),
            AiCallResult::Refused === $exchange->result => AiReasons::refused(),
            default => AiReasons::requestRejected(),
        };

        if (null !== $check) {
            ++$state->invalidAnswers;
        }

        return $this->answered($context, $record, $answer, $reason, $final, check: $check);
    }

    private function publish(SectionContext $context, FeedRecord $record, Game $game, NewsAnswer $answer, NewsRunState $state): CollectedItem
    {
        $content = $answer->content ?? throw new \LogicException('Only an answer with texts is published.');
        $sourceUrl = (string) $record->sourceUrl;
        $now = $this->clock->now();

        $written = $this->transactions->transactional(function () use ($context, $record, $game, $answer, $content, $sourceUrl, $now): ProcessedRecord {
            $news = new News($content, new NewsSeo(null, null, null), NewsStatus::Published, $record->publishedAt, 0, $game, $sourceUrl, $now);
            $this->news->save($news);

            return $this->journal->write($context, self::CODE, $sourceUrl, $record->feed->gameSlug(), static function (ProcessedRecord $entry, \DateTimeImmutable $now) use ($news, $answer): void {
                $entry->countAttempt($now);
                $entry->settle(ItemOutcome::Added, null, true, $news->id(), $now);
                $entry->keep(self::kept($answer), $now);
            });
        });

        $this->cache->invalidateTags([NewsCacheTags::NEWS]);

        $newsId = $written->entityId() ?? throw new \LogicException('A published record keeps the id of its news.');
        ++$state->published;
        $state->publishedToday[$record->feed->gameSlug()] = ($state->publishedToday[$record->feed->gameSlug()] ?? 0) + 1;
        $state->linkedSources[SourceUrlKey::of($sourceUrl)] = $newsId;

        return $this->item($context, $record, null, EntityRef::news($newsId), $written->attempts(), false, note: $answer->note);
    }

    /**
     * A record the AI service answered about and that is not published: the attempt is counted.
     */
    private function answered(SectionContext $context, FeedRecord $record, ?NewsAnswer $answer, ItemReason $reason, bool $final, ?EntityRef $entity = null, ?string $check = null): CollectedItem
    {
        $written = $this->journal->write($context, self::CODE, (string) $record->sourceUrl, $record->feed->gameSlug(), static function (ProcessedRecord $entry, \DateTimeImmutable $now) use ($answer, $reason, $final, $entity): void {
            $entry->countAttempt($now);
            $entry->settle(ItemOutcome::Skipped, $reason->code, $final, $entity?->id, $now);

            if (true === $answer?->hasForm()) {
                $entry->keep(self::kept($answer), $now);
            }
        });

        return $this->item($context, $record, $reason, $entity, $written->attempts(), !$final, $check, $answer?->note);
    }

    /**
     * A record put off or skipped before the AI service: the journal keeps the reason (not in a dry run).
     */
    private function settle(SectionContext $context, FeedRecord $record, ?ProcessedRecord $entry, ItemReason $reason, bool $final, ?EntityRef $entity = null): CollectedItem
    {
        $attempts = $entry?->attempts() ?? 0;

        if (!$context->dryRun) {
            $attempts = $this->journal->write($context, self::CODE, (string) $record->sourceUrl, $record->feed->gameSlug(), static function (ProcessedRecord $written, \DateTimeImmutable $now) use ($reason, $final, $entity): void {
                $written->settle(ItemOutcome::Skipped, $reason->code, $final, $entity?->id, $now);
            })->attempts();
        }

        return $this->item($context, $record, $reason, $entity, $attempts, !$final);
    }

    /**
     * @param ItemReason|null $reason null — the news was published
     */
    private function item(SectionContext $context, FeedRecord $record, ?ItemReason $reason, ?EntityRef $entity = null, ?int $attempts = null, ?bool $willRetry = null, ?string $check = null, ?string $note = null): CollectedItem
    {
        $published = null === $reason;

        return new CollectedItem(
            $published ? ItemOutcome::Added : ItemOutcome::Skipped,
            $reason,
            $record->title,
            $record->feed->gameName(),
            $record->sourceUrl,
            $entity,
            match (true) {
                !$published => 'Пропущена',
                $context->dryRun => 'Была бы опубликована',
                default => 'Опубликована',
            },
            $record->publishedAt,
            $note,
            $attempts,
            $willRetry,
            $check,
        );
    }

    /**
     * What the section "leagues" may use later: the kind of the record and the league block, still to be checked there.
     *
     * @return array{kind: string|null, league: array<string, mixed>|null}
     */
    private static function kept(NewsAnswer $answer): array
    {
        return ['kind' => $answer->kind, 'league' => $answer->league];
    }

    /**
     * @return array<int, string> id => Russian title of the news of the game for the last days, any status, newest first
     */
    private function recentNews(Game $game): array
    {
        $since = $this->clock->now()->sub(new \DateInterval(\sprintf('P%dD', NewsPrompt::RECENT_NEWS_DAYS)));
        $recent = [];

        foreach ($this->news->findRecentOfGame($game, $since, NewsPrompt::RECENT_NEWS_LIMIT) as $news) {
            $recent[$news->id()] = $news->title()->resolve(Locale::Ru, Locale::En);
        }

        return $recent;
    }

    /**
     * @return array<string, int> comparison key of the source address => id of the first news with it, any status
     */
    private function linkedSources(): array
    {
        $linked = [];

        foreach ($this->sources->withSourceUrl() as $source) {
            $linked[SourceUrlKey::of($source->sourceUrl)] ??= $source->id;
        }

        return $linked;
    }

    private function game(string $slug, NewsRunState $state): ?Game
    {
        if (!\array_key_exists($slug, $state->games)) {
            $state->games[$slug] = $this->games->findBySlug($slug);
        }

        return $state->games[$slug];
    }
}
