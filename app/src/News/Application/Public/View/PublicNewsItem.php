<?php

declare(strict_types=1);

namespace App\News\Application\Public\View;

use App\Catalog\Application\Public\View\PublicGame;

final readonly class PublicNewsItem
{
    public function __construct(
        public int $id,
        public string $title,
        public ?string $shortDescription,
        /** Plain text or HTML without scripts and other unsafe markup; HTML when it matches /<[a-z][\s\S]*>/i. */
        public string $content,
        public ?string $imageUrl,
        public int $likesCount,
        public \DateTimeImmutable $publishedAt,
        /** Last change of the visible content; equals publishedAt when the content was never changed. */
        public \DateTimeImmutable $modifiedAt,
        /** Game of the news; null when there is none or the game is switched off. */
        public ?PublicGame $game,
        /** Link to the original of the news. */
        public ?string $sourceUrl,
        /** Whether the current user has liked the news; false for guests. */
        public bool $liked,
    ) {
    }

    public function withLiked(bool $liked): self
    {
        return new self($this->id, $this->title, $this->shortDescription, $this->content, $this->imageUrl, $this->likesCount, $this->publishedAt, $this->modifiedAt, $this->game, $this->sourceUrl, $liked);
    }
}
