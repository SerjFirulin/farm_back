<?php

declare(strict_types=1);

namespace App\Cms\Presentation\Http\Response;

use App\Cms\Domain\Model\Page;
use App\Cms\Domain\Model\PageStatus;

final readonly class PageView
{
    /**
     * @param array<string, string> $title
     * @param array<string, string> $content
     */
    public function __construct(
        public int $id,
        public string $slug,
        public array $title,
        public array $content,
        public PageStatus $status,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromPage(Page $page): self
    {
        return new self(
            $page->id(),
            $page->slug(),
            $page->title()->toArray(),
            $page->content()->toArray(),
            $page->status(),
            $page->createdAt(),
            $page->updatedAt(),
        );
    }
}
