<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Feed;

use App\ContentCollection\Domain\Model\CollectionWarning;
use App\ContentCollection\Domain\Model\SectionReason;

/**
 * A feed as read in a run: its records within the window, or why it was not read.
 */
final readonly class FeedReadResult
{
    /**
     * @param list<FeedRecord> $records records published within the window, and invalid records, in the order of the feed
     */
    private function __construct(
        public SourceFeed $feed,
        public array $records,
        public ?SectionReason $failure,
        public ?string $detail,
    ) {
    }

    /**
     * @param list<FeedRecord> $records
     */
    public static function read(SourceFeed $feed, array $records): self
    {
        return new self($feed, $records, null, null);
    }

    public static function failed(SourceFeed $feed, SectionReason $failure, string $detail): self
    {
        return new self($feed, [], $failure, $detail);
    }

    public function isRead(): bool
    {
        return null === $this->failure;
    }

    /**
     * "Лента не прочитана" for the section (contract, 2.5); null when the feed was read.
     */
    public function warning(): ?CollectionWarning
    {
        if (null === $this->failure) {
            return null;
        }

        return new CollectionWarning('feed_failed', \sprintf('Лента «%s» не прочитана: %s', $this->feed->title(), $this->failure->text), $this->detail);
    }
}
