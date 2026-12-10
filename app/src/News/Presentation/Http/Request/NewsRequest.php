<?php

declare(strict_types=1);

namespace App\News\Presentation\Http\Request;

use App\News\Application\Admin\NewsData;
use App\News\Domain\Model\NewsContent;
use App\News\Domain\Model\NewsStatus;
use App\Shared\Presentation\Http\Request\LocalizedTextRequest;
use App\Shared\Presentation\Http\Request\LongLocalizedTextRequest;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class NewsRequest
{
    public function __construct(
        #[Assert\Valid]
        public LocalizedTextRequest $title,

        #[Assert\Valid]
        public LongLocalizedTextRequest $content,

        #[Assert\NotBlank]
        #[Assert\Choice(callback: [NewsStatus::class, 'values'])]
        public string $status,

        #[Assert\Valid]
        public ?LocalizedTextRequest $shortDescription = null,

        /** For "published": empty means now, a future date schedules the publication. */
        public ?\DateTimeImmutable $publishedAt = null,

        #[Assert\PositiveOrZero]
        public int $likesCount = 0,

        /** Uploaded image id; null removes the image. */
        #[Assert\Positive]
        public ?int $imageId = null,
    ) {
    }

    public function toData(): NewsData
    {
        return new NewsData(
            new NewsContent($this->title->toLocalizedText(), $this->shortDescription?->toLocalizedText(), $this->content->toLocalizedText()),
            NewsStatus::from($this->status),
            $this->publishedAt,
            $this->likesCount,
            $this->imageId,
        );
    }
}
