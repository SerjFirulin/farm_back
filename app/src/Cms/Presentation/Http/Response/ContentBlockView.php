<?php

declare(strict_types=1);

namespace App\Cms\Presentation\Http\Response;

use App\Cms\Domain\Model\ContentBlock;
use App\Media\Application\MediaUrls;
use App\Media\Presentation\Http\Response\MediaReference;

final readonly class ContentBlockView
{
    /**
     * @param array<string, string>|null $title
     * @param array<string, string>|null $content
     */
    public function __construct(
        public int $id,
        public string $code,
        public ?array $title,
        public ?array $content,
        public ?MediaReference $image,
        public int $position,
        public bool $isActive,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromBlock(ContentBlock $block, MediaUrls $media): self
    {
        return new self(
            $block->id(),
            $block->code(),
            $block->title()?->toArray(),
            $block->content()?->toArray(),
            MediaReference::of($block->image(), $media),
            $block->position(),
            $block->isActive(),
            $block->createdAt(),
            $block->updatedAt(),
        );
    }
}
