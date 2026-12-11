<?php

declare(strict_types=1);

namespace App\Cms\Presentation\Http\Request;

use App\Cms\Application\Admin\PageData;
use App\Cms\Domain\Model\PageStatus;
use App\Shared\Presentation\Http\Request\LongLocalizedTextRequest;
use App\Shared\Presentation\Http\Request\ShortLocalizedTextRequest;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PageRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public string $slug,

        #[Assert\Valid]
        public ShortLocalizedTextRequest $title,

        #[Assert\Valid]
        public LongLocalizedTextRequest $content,

        #[Assert\NotBlank]
        #[Assert\Choice(callback: [PageStatus::class, 'values'])]
        public string $status,
    ) {
    }

    public function toData(): PageData
    {
        return new PageData($this->slug, $this->title->toLocalizedText(), $this->content->toLocalizedText(), PageStatus::from($this->status));
    }
}
