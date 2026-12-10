<?php

declare(strict_types=1);

namespace App\Seo\Presentation\Http\Request;

use App\Seo\Domain\Model\SeoPageType;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SeoListQuery
{
    public function __construct(
        #[Assert\Choice(callback: [SeoPageType::class, 'values'])]
        public ?string $pageType = null,
    ) {
    }

    public function pageType(): ?SeoPageType
    {
        return null === $this->pageType ? null : SeoPageType::from($this->pageType);
    }
}
