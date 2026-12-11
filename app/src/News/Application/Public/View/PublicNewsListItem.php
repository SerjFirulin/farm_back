<?php

declare(strict_types=1);

namespace App\News\Application\Public\View;

use App\Catalog\Application\Public\View\PublicGame;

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
        /** Game of the news; null when there is none or the game is switched off. */
        public ?PublicGame $game,
        /** Whether the current user has liked the news; false for guests. */
        public bool $liked,
    ) {
    }

    public function withLiked(bool $liked): self
    {
        return new self($this->id, $this->title, $this->shortDescription, $this->imageUrl, $this->likesCount, $this->publishedAt, $this->modifiedAt, $this->game, $liked);
    }
}
