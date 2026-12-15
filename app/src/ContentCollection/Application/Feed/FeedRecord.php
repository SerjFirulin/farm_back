<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Feed;

/**
 * One record of a feed. Everything but the feed is untrusted text of the source.
 * A record without the address or the publication time is kept: the section reports it as "invalid_item".
 */
final readonly class FeedRecord
{
    /**
     * @param string|null             $sourceUrl   address built by the code from the number of the record
     * @param string|null             $title       title at the source; for Telegram the first 100 characters of the text
     * @param \DateTimeImmutable|null $publishedAt publication time at the source, UTC
     * @param string                  $text        text without HTML, spaces collapsed, at most FeedText::MAX_LENGTH characters
     * @param bool                    $truncated   the text was longer and was cut
     */
    public function __construct(
        public SourceFeed $feed,
        public ?string $sourceUrl,
        public ?string $title,
        public ?\DateTimeImmutable $publishedAt,
        public string $text,
        public bool $truncated,
    ) {
    }

    public function isValid(): bool
    {
        return null !== $this->sourceUrl && null !== $this->publishedAt;
    }
}
