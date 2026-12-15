<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\ContentCollection\Application\Ai\AiJson;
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
use App\ContentCollection\Domain\LeagueCardWriteRepository;
use App\ContentCollection\Domain\Model\AiCallResult;
use App\ContentCollection\Domain\Model\CollectedItem;
use App\ContentCollection\Domain\Model\CollectionWarning;
use App\ContentCollection\Domain\Model\EntityRef;
use App\ContentCollection\Domain\Model\ItemChange;
use App\ContentCollection\Domain\Model\ItemOutcome;
use App\ContentCollection\Domain\Model\ItemReason;
use App\ContentCollection\Domain\Model\LeagueCardWrite;
use App\ContentCollection\Domain\Model\ProcessedRecord;
use App\ContentCollection\Domain\Model\SectionNotice;
use App\ContentCollection\Domain\Model\SectionResult;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\Locale;
use App\Shared\Domain\LocalizedText;
use Psr\Clock\ClockInterface;

/**
 * Section "Карточки лиг и сезонов" (T-166, document analyst, 4): date, time and description of the league cards of
 * poe2, diablo-4 and last-epoch by the Steam news of the game. Without a key or with wrong settings it reads nothing and
 * sends nothing.
 *
 * Only records with signs of a league in the title are considered, the oldest first. The league block comes from the
 * answer the section "news" already got about the record (it runs first), from an earlier answer of this section, or from
 * a short request "task: league". The block is checked by LeagueBlockCheck before anything is written. Then, against the card:
 * - a new league (its name is not in the first line of the card, its start is later): date, time and description change
 *   together, even over values entered by hand — they belonged to the previous league;
 * - the same league: only date and time, and only when the card has the values this section wrote; a value entered by
 *   hand is not overwritten, the record shows both values (manual_value_differs);
 * - at most one change of a card in 24 hours; the card changes also without a news about the league.
 * The name, the link, the logo, the VIP mark, the activity and the placement of the card are never changed.
 */
final readonly class LeaguesSection implements CollectionSection
{
    public const string CODE = 'leagues';

    /** @var list<SourceFeed> */
    public const array FEEDS = [SourceFeed::PathOfExile2, SourceFeed::Diablo4, SourceFeed::LastEpoch];

    /** Attempts of the AI service per record (document analyst, 2.4): after the second failed one the record is skipped for good. */
    public const int MAX_ATTEMPTS = 2;

    /** The section whose answers carry the league block of a record (its journal keeps the block). */
    private const string NEWS_SECTION = 'news';

    /** Where the league block of a record came from. */
    private const string FROM_SERVICE = 'service';
    private const string FROM_NEWS = 'news';
    private const string FROM_KEPT = 'kept';

    public function __construct(
        private AiSettingsProvider $settings,
        private FeedReader $feeds,
        private ContentAi $ai,
        private ProcessedRecords $journal,
        private LeagueCardLookup $cards,
        private LeagueCardWriter $writer,
        private LeagueCardWriteRepository $writes,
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
        return 'Карточки лиг и сезонов';
    }

    public function source(): string
    {
        return 'RSS Steam (PoE 2, Diablo IV, Last Epoch); разбор — ИИ-сервис';
    }

    public function position(): int
    {
        return 3;
    }

    /**
     * No limit per run: a card changes at most once in 24 hours.
     */
    public function limitPerRun(): ?int
    {
        return null;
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

        [$cards, $warnings] = $this->changeableCards();

        if ([] === $cards) {
            return SectionResult::skipped(LeagueReasons::noCards(), warnings: $warnings);
        }

        $feeds = array_values(array_filter(self::FEEDS, static fn (SourceFeed $feed): bool => \array_key_exists($feed->gameSlug(), $cards)));
        $batch = $this->feeds->readBatch($context, $settings, $feeds);
        $warnings = [...$warnings, ...$batch->warnings];

        if ($batch->allFailed) {
            return SectionResult::failed(AiReasons::allSourcesFailed(), warnings: $warnings);
        }

        $records = self::leagueRecords($batch->records);
        $sourceUrls = array_map(static fn (FeedRecord $record): string => (string) $record->sourceUrl, $records);
        $journal = $this->journal->of(self::CODE, $sourceUrls);
        $newsJournal = $this->journal->of(self::NEWS_SECTION, $sourceUrls);
        $state = new LeaguesRunState($cards);
        $items = [];
        $known = 0;

        foreach ($records as $record) {
            $sourceUrl = (string) $record->sourceUrl;
            $entry = $journal[$sourceUrl] ?? null;

            if (null !== $entry && $entry->isFinal()) {
                ++$known;

                continue;
            }

            $items[] = $this->consider($context, $settings, $record, $entry, $newsJournal[$sourceUrl] ?? null, $state);
        }

        foreach ($state->changedRecently as $gameName) {
            $warnings[] = LeagueReasons::cardChangedRecentlyWarning($gameName);
        }

        if ($state->invalidAnswers >= 3) {
            $warnings[] = AiReasons::invalidAnswers($state->invalidAnswers);
        }

        if ($state->dailyLimitReached) {
            $warnings[] = AiReasons::dailyLimitReached($settings->callsPerDay);
        }

        $received = \count($batch->records);

        return null === $state->failure
            ? SectionResult::ok($received, $items, $known, $warnings)
            : SectionResult::failed($state->failure, $state->failureDetail, $received, $items, $known, $warnings);
    }

    /**
     * The cards the section may change (document analyst, 4.1): a game without a card, with several or with a card
     * switched off by the administrator is a warning of the section, its feed is not needed.
     *
     * @return array{array<string, LeagueCard>, list<CollectionWarning>}
     */
    private function changeableCards(): array
    {
        $cards = [];
        $warnings = [];

        foreach (self::FEEDS as $feed) {
            $card = $this->cards->find($feed->gameSlug());

            if (null === $card) {
                $warnings[] = LeagueReasons::cardNotFound($feed->gameName());
            } elseif (!$card->active) {
                $warnings[] = LeagueReasons::cardInactive($feed->gameName());
            } else {
                $cards[$feed->gameSlug()] = $card;
            }
        }

        return [$cards, $warnings];
    }

    /**
     * Records with an address, a time and signs of a league in the title (document analyst, 4.2), the oldest first.
     *
     * @param list<FeedRecord> $records
     *
     * @return list<FeedRecord>
     */
    private static function leagueRecords(array $records): array
    {
        $leagues = array_values(array_filter($records, static fn (FeedRecord $record): bool => $record->isValid() && LeagueSigns::inTitle($record)));
        usort($leagues, static fn (FeedRecord $a, FeedRecord $b): int => $a->publishedAt <=> $b->publishedAt);

        return $leagues;
    }

    private function consider(SectionContext $context, AiSettings $settings, FeedRecord $record, ?ProcessedRecord $entry, ?ProcessedRecord $newsEntry, LeaguesRunState $state): CollectedItem
    {
        $kept = $entry?->data();

        if (null !== $kept && \array_key_exists('league', $kept)) {
            return $this->decide($context, $record, $this->checkBlock($kept['league'], $record), $entry, $newsEntry, $state, self::FROM_KEPT, $kept['league']);
        }

        $newsData = $newsEntry?->data();

        if (0 === ($entry?->attempts() ?? 0) && null !== $newsData && \array_key_exists('league', $newsData)) {
            return $this->decide($context, $record, $this->checkBlock($newsData['league'], $record), $entry, $newsEntry, $state, self::FROM_NEWS, $newsData['league']);
        }

        if ($context->dryRun) {
            return $this->plan($context, $settings, $record, $entry, $state);
        }

        return $this->ask($context, $settings, $record, $entry, $newsEntry, $state);
    }

    /**
     * A dry run without a league block: what would be sent to the AI service within the limits; nothing is sent.
     */
    private function plan(SectionContext $context, AiSettings $settings, FeedRecord $record, ?ProcessedRecord $entry, LeaguesRunState $state): CollectedItem
    {
        $card = $this->card($record, $state);
        $obstacle = $this->ai->obstacle($context, $settings, $state->planned);

        if (null !== $obstacle) {
            $state->dailyLimitReached = $state->dailyLimitReached || AiReasons::DAILY_LIMIT === $obstacle->code;

            return $this->item($context, $record, $card, $obstacle, $entry?->attempts() ?? 0, true);
        }

        ++$state->planned;

        return $this->item($context, $record, $card, AiReasons::wouldAsk(), $entry?->attempts() ?? 0, null);
    }

    private function ask(SectionContext $context, AiSettings $settings, FeedRecord $record, ?ProcessedRecord $entry, ?ProcessedRecord $newsEntry, LeaguesRunState $state): CollectedItem
    {
        $card = $this->card($record, $state);
        $outcome = $this->ai->ask($context, $settings, self::CODE, $record->sourceUrl, LeaguePrompt::build($record, $card));
        $exchange = $outcome->exchange;

        if (null === $exchange) {
            $reason = $outcome->itemReason ?? throw new \LogicException('An outcome without an answer has a reason.');

            if (null === $state->failure && null !== $outcome->failure) {
                $state->failure = $outcome->failure;
                $state->failureDetail = $outcome->detail;
            } elseif (null === $state->failure && AiReasons::NOT_CALLED === $reason->code) {
                $stop = $this->ai->stopOfRun($context);
                $state->failure = $stop?->failure;
                $state->failureDetail = $stop?->detail;
            }

            $state->dailyLimitReached = $state->dailyLimitReached || AiReasons::DAILY_LIMIT === $reason->code;
            $attempts = $this->remember($context, $record, $entry, $card, $reason, false, false, null);

            return $this->item($context, $record, $card, $reason, $attempts, true);
        }

        if (AiCallResult::Refused === $exchange->result || AiCallResult::Rejected === $exchange->result) {
            $reason = AiCallResult::Refused === $exchange->result ? AiReasons::refused() : AiReasons::requestRejected();
            $final = ($entry?->attempts() ?? 0) + 1 >= self::MAX_ATTEMPTS;
            $attempts = $this->remember($context, $record, $entry, $card, $reason, $final, true, null);

            return $this->item($context, $record, $card, $reason, $attempts, !$final);
        }

        if (AiCallResult::Answered !== $exchange->result) {
            return $this->decide($context, $record, LeagueAnswer::invalid(LeagueBlockCheck::SCHEMA), $entry, $newsEntry, $state, self::FROM_SERVICE, null);
        }

        $text = (string) $exchange->text;
        $answer = LeagueBlockCheck::answer($text, self::sourceText($record), self::publishedAt($record));

        return $this->decide($context, $record, $answer, $entry, $newsEntry, $state, self::FROM_SERVICE, AiJson::object($text)['league'] ?? null);
    }

    /**
     * The block against the card (document analyst, 4.3–4.5).
     *
     * @param mixed $rawBlock the block as received, kept with an answer of this section for the next runs
     */
    private function decide(SectionContext $context, FeedRecord $record, LeagueAnswer $answer, ?ProcessedRecord $entry, ?ProcessedRecord $newsEntry, LeaguesRunState $state, string $origin, mixed $rawBlock): CollectedItem
    {
        $card = $this->card($record, $state);
        $block = $answer->block;

        if (null === $block) {
            return $this->invalid($context, $record, $entry, $card, $state, (string) $answer->failedCheck, $answer->note, $origin);
        }

        $keep = self::FROM_NEWS === $origin ? null : ['league' => $rawBlock];
        $counted = self::FROM_SERVICE === $origin;
        $start = $block->start;

        if (null === $start || !$block->hasStart()) {
            $attempts = $this->remember($context, $record, $entry, $card, LeagueReasons::noStartTime(), true, $counted, $keep);

            return $this->item($context, $record, $card, LeagueReasons::noStartTime(), $attempts, false, note: $answer->note);
        }

        $newLeague = !LeagueBlockCheck::namesLeagueOf((string) $block->name, $card->description);
        $description = null;

        if ($newLeague) {
            $current = $card->openingMoment();

            if (null !== $current && $start->moscowMoment() <= $current) {
                return $this->invalid($context, $record, $entry, $card, $state, LeagueBlockCheck::EARLIER_LEAGUE, $answer->note, $origin);
            }

            $cardDescription = $block->cardDescription;

            if (null === $cardDescription || !LeagueBlockCheck::descriptionPasses($block, $card->description, self::sourceText($record))) {
                return $this->invalid($context, $record, $entry, $card, $state, LeagueBlockCheck::DESCRIPTION, $answer->note, $origin);
            }

            $description = new LocalizedText(['ru' => $cardDescription['ru'], 'en' => $cardDescription['en']]);
        }

        $changes = self::changes($card, $start, $description);

        if ([] === $changes) {
            $attempts = $this->remember($context, $record, $entry, $card, LeagueReasons::cardUnchanged(), true, $counted, $keep);

            return $this->item($context, $record, $card, LeagueReasons::cardUnchanged(), $attempts, false, note: $answer->note);
        }

        $changedInRun = \array_key_exists($card->serverId, $state->changedInRun);
        $lastWrite = $this->writes->findByServerId($card->serverId);
        $writtenBySection = $changedInRun || true === $lastWrite?->wroteOpening($card->openingDate, $card->openingTime);

        if (!$newLeague && !$writtenBySection) {
            $attempts = $this->remember($context, $record, $entry, $card, LeagueReasons::manualValueDiffers(), true, $counted, $keep);

            return $this->item($context, $record, $card, LeagueReasons::manualValueDiffers(), $attempts, false, note: $answer->note, changes: $changes);
        }

        if ($changedInRun || true === $lastWrite?->isRecent($this->clock->now())) {
            $state->changedRecently[$record->feed->gameSlug()] = $record->feed->gameName();
            $attempts = $this->remember($context, $record, $entry, $card, LeagueReasons::cardChangedRecently(), false, $counted, $keep);

            return $this->item($context, $record, $card, LeagueReasons::cardChangedRecently(), $attempts, true, note: $answer->note, changes: $changes);
        }

        return $this->change($context, $record, $entry, $newsEntry, $card, $start, $description, $changes, $state, $counted, $keep, $answer->note);
    }

    /**
     * Date and time (and the description of a new league) are written together with the memory of the section and the
     * journal; the cache of the game is cleared after the transaction.
     *
     * @param list<ItemChange>          $changes
     * @param array<string, mixed>|null $keep
     */
    private function change(SectionContext $context, FeedRecord $record, ?ProcessedRecord $entry, ?ProcessedRecord $newsEntry, LeagueCard $card, LeagueStart $start, ?LocalizedText $description, array $changes, LeaguesRunState $state, bool $counted, ?array $keep, ?string $note): CollectedItem
    {
        $attempts = ($entry?->attempts() ?? 0) + ($counted ? 1 : 0);

        if (!$context->dryRun) {
            $attempts = $this->transactions->transactional(function () use ($context, $record, $entry, $card, $start, $description, $counted, $keep): int {
                $now = $this->clock->now();
                $this->writer->write($card, $start->moscowDate, $start->moscowTime, $description, $now);
                $this->rememberWrite($card, $start, $description, $now);

                return $this->remember($context, $record, $entry, $card, null, true, $counted, $keep);
            });

            $this->cache->invalidateTags([CatalogCacheTags::game($card->gameId)]);
        }

        $state->cards[$card->gameSlug] = $card->with($start->moscowDate, $start->moscowTime, $description ?? $card->description);
        $state->changedInRun[$card->serverId] = true;
        $warnings = [];

        if (null === $newsEntry?->entityId()) {
            $warnings[] = LeagueReasons::noNewsForLeague();
        }

        if (!$card->placed) {
            $warnings[] = LeagueReasons::cardNotVisible();
        }

        return $this->item($context, $record, $card, null, $attempts, false, note: $note, changes: $changes, warnings: $warnings);
    }

    /**
     * An answer that did not pass a check: nothing is written into the card. An answer of the service or of the section
     * "news" counts as an attempt; after the second the record is skipped for good.
     */
    private function invalid(SectionContext $context, FeedRecord $record, ?ProcessedRecord $entry, LeagueCard $card, LeaguesRunState $state, string $check, ?string $note, string $origin): CollectedItem
    {
        $counted = self::FROM_KEPT !== $origin;
        $final = ($entry?->attempts() ?? 0) + ($counted ? 1 : 0) >= self::MAX_ATTEMPTS;
        $reason = AiReasons::invalidAnswer(LeagueBlockCheck::CHECK_TEXTS[$check]);
        ++$state->invalidAnswers;
        $attempts = $this->remember($context, $record, $entry, $card, $reason, $final, $counted, null);

        return $this->item($context, $record, $card, $reason, $attempts, !$final, $check, $note);
    }

    private function rememberWrite(LeagueCard $card, LeagueStart $start, ?LocalizedText $description, \DateTimeImmutable $now): void
    {
        $write = $this->writes->findByServerId($card->serverId);

        if (null === $write) {
            $write = new LeagueCardWrite($card->serverId, $start->moscowDate, $start->moscowTime, $description?->toArray(), $now);
        } else {
            $write->rewrite($start->moscowDate, $start->moscowTime, $description?->toArray() ?? $write->description(), $now);
        }

        $this->writes->save($write);
    }

    /**
     * The journal keeps the result of the record (not in a dry run).
     *
     * @param ItemReason|null           $reason  null — the card was changed
     * @param bool                      $counted an answer of the AI service about the record counts as an attempt
     * @param array<string, mixed>|null $keep    the league block of an answer of this section, for the next runs
     *
     * @return int attempts of the AI service about the record
     */
    private function remember(SectionContext $context, FeedRecord $record, ?ProcessedRecord $entry, LeagueCard $card, ?ItemReason $reason, bool $final, bool $counted, ?array $keep): int
    {
        if ($context->dryRun) {
            return $entry?->attempts() ?? 0;
        }

        $serverId = $card->serverId;

        return $this->journal->write($context, self::CODE, (string) $record->sourceUrl, $record->feed->gameSlug(), static function (ProcessedRecord $written, \DateTimeImmutable $now) use ($reason, $final, $counted, $keep, $serverId): void {
            if ($counted) {
                $written->countAttempt($now);
            }

            $written->settle(null === $reason ? ItemOutcome::Changed : ItemOutcome::Skipped, $reason?->code, $final, $serverId, $now);
            $written->keep($keep, $now);
        })->attempts();
    }

    /**
     * @param ItemReason|null         $reason   null — the card was changed
     * @param list<ItemChange>|null   $changes
     * @param list<CollectionWarning> $warnings
     */
    private function item(SectionContext $context, FeedRecord $record, LeagueCard $card, ?ItemReason $reason, int $attempts, ?bool $willRetry, ?string $check = null, ?string $note = null, ?array $changes = null, array $warnings = []): CollectedItem
    {
        $changed = null === $reason;

        return new CollectedItem(
            $changed ? ItemOutcome::Changed : ItemOutcome::Skipped,
            $reason,
            $record->title,
            $record->feed->gameName(),
            $record->sourceUrl,
            EntityRef::leagueCard($card->serverId, $card->gameSlug),
            match (true) {
                !$changed => 'Пропущена',
                $context->dryRun => 'Была бы изменена',
                default => 'Изменена',
            },
            $record->publishedAt,
            $note,
            $attempts,
            $willRetry,
            $check,
            $changes,
            $warnings,
        );
    }

    /**
     * "Before → after" of the fields that differ: date and time in Moscow time, the description only of a new league.
     *
     * @return list<ItemChange>
     */
    private static function changes(LeagueCard $card, LeagueStart $start, ?LocalizedText $description): array
    {
        $changes = [];

        if ($card->openingDate !== $start->moscowDate) {
            $changes[] = LeagueReasons::openingDate($card->openingDate, $start->moscowDate);
        }

        if ($card->openingTime !== $start->moscowTime) {
            $changes[] = LeagueReasons::openingTime($card->openingTime, $start->moscowTime);
        }

        if (null === $description) {
            return $changes;
        }

        $before = [Locale::Ru->value => $card->description?->in(Locale::Ru), Locale::En->value => $card->description?->in(Locale::En)];

        if ($before['ru'] !== $description->in(Locale::Ru)) {
            $changes[] = LeagueReasons::descriptionRu($before['ru'], $description->in(Locale::Ru));
        }

        if ($before['en'] !== $description->in(Locale::En)) {
            $changes[] = LeagueReasons::descriptionEn($before['en'], $description->in(Locale::En));
        }

        return $changes;
    }

    private function checkBlock(mixed $block, FeedRecord $record): LeagueAnswer
    {
        return LeagueBlockCheck::block($block, self::sourceText($record), self::publishedAt($record));
    }

    private function card(FeedRecord $record, LeaguesRunState $state): LeagueCard
    {
        return $state->cards[$record->feed->gameSlug()] ?? throw new \LogicException('Only feeds of changeable cards are read.');
    }

    private static function sourceText(FeedRecord $record): string
    {
        return ($record->title ?? '')."\n".$record->text;
    }

    private static function publishedAt(FeedRecord $record): \DateTimeImmutable
    {
        return $record->publishedAt ?? throw new \LogicException('Only records with a time are considered.');
    }
}
