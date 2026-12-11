<?php

declare(strict_types=1);

namespace App\News\Application\Public\View;

/**
 * News in the public list: the same as {@see PublicNewsItem} but without the text, which can be up to
 * 100 000 characters per news. The text is returned only for one news.
 */
final readonly class PublicNewsListItem
{
    public function __construct(
        public int $id,
        public string $title,
        public ?string $shortDescription,
        public ?string $imageUrl,
        public int $likesCount,
        public \DateTimeImmutable $publishedAt,
        /** Last change of the visible content; equals publishedAt when the content was never changed. */
        public \DateTimeImmutable $modifiedAt,
        /** Whether the current user has liked the news; false for guests. */
        public bool $liked,
    ) {
    }

    public function withLiked(bool $liked): self
    {
        return new self($this->id, $this->title, $this->shortDescription, $this->imageUrl, $this->likesCount, $this->publishedAt, $this->modifiedAt, $liked);
    }
}
