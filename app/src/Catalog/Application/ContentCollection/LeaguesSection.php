<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\ContentCollection\Application\Ai\AiReadiness;
use App\ContentCollection\Application\Ai\AiReasons;
use App\ContentCollection\Application\Ai\AiSettingsProvider;
use App\ContentCollection\Application\Feed\FeedReader;
use App\ContentCollection\Application\Feed\SourceFeed;
use App\ContentCollection\Application\Section\CollectionSection;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\Model\SectionNotice;
use App\ContentCollection\Domain\Model\SectionResult;

/**
 * Section "Карточки лиг и сезонов" (T-166, document analyst, 4): date, time and description of the league cards of
 * poe2, diablo-4 and last-epoch by the Steam news of the game. It runs after "news" and takes the league block that
 * section already got from the AI service. Without a key or with wrong settings it reads nothing and sends nothing.
 */
final readonly class LeaguesSection implements CollectionSection
{
    public const string CODE = 'leagues';

    /** @var list<SourceFeed> */
    public const array FEEDS = [SourceFeed::PathOfExile2, SourceFeed::Diablo4, SourceFeed::LastEpoch];

    public function __construct(
        private AiSettingsProvider $settings,
        private FeedReader $feeds,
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

        $batch = $this->feeds->readBatch($context, $settings, self::FEEDS);

        if ($batch->allFailed) {
            return SectionResult::failed(AiReasons::allSourcesFailed(), warnings: $batch->warnings);
        }

        // Cards, the league block and the changes: П5.
        return SectionResult::ok(\count($batch->records), [], 0, $batch->warnings);
    }
}
