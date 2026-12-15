<?php

declare(strict_types=1);

namespace App\News\Application\ContentCollection;

use App\ContentCollection\Application\Ai\AiReadiness;
use App\ContentCollection\Application\Ai\AiReasons;
use App\ContentCollection\Application\Ai\AiSettings;
use App\ContentCollection\Application\Ai\AiSettingsProvider;
use App\ContentCollection\Application\Feed\FeedReader;
use App\ContentCollection\Application\Feed\SourceFeed;
use App\ContentCollection\Application\Section\CollectionSection;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\Model\SectionNotice;
use App\ContentCollection\Domain\Model\SectionResult;

/**
 * Section "Новости" (T-166, document analyst, 3): news of the allowed feeds retold in Russian and English by the AI service
 * and published at once. Without a key or with wrong settings it reads nothing and sends nothing.
 */
final readonly class NewsSection implements CollectionSection
{
    public const string CODE = 'news';

    /** @var list<SourceFeed> */
    public const array FEEDS = [SourceFeed::PathOfExile2, SourceFeed::Diablo4, SourceFeed::LastEpoch, SourceFeed::CounterStrike2, SourceFeed::Lineage2];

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

        // Selection, the AI service and publication of the records: П4.
        return SectionResult::ok(\count($batch->records), [], 0, $batch->warnings);
    }
}
