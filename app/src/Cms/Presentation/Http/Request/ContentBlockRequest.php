<?php

declare(strict_types=1);

namespace App\Cms\Presentation\Http\Request;

use App\Cms\Application\Admin\ContentBlockData;
use App\Shared\Presentation\Http\Request\LongLocalizedTextRequest;
use App\Shared\Presentation\Http\Request\ShortLocalizedTextRequest;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ContentBlockRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 64)]
        public string $code,

        #[Assert\Valid]
        public ?ShortLocalizedTextRequest $title = null,

        #[Assert\Valid]
        public ?LongLocalizedTextRequest $content = null,

        /** Uploaded image id; null removes the image. */
        #[Assert\Positive]
        public ?int $imageId = null,

        #[Assert\PositiveOrZero]
        public int $position = 0,

        public bool $isActive = true,
    ) {
    }

    public function toData(): ContentBlockData
    {
        return new ContentBlockData(
            $this->code,
            $this->title?->toLocalizedText(),
            $this->content?->toLocalizedText(),
            $this->imageId,
            $this->position,
            $this->isActive,
        );
    }
}
