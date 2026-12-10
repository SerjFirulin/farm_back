<?php

declare(strict_types=1);

namespace App\Cms\Presentation\Http\Request;

use App\Cms\Domain\Model\PageStatus;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PageListQuery
{
    public function __construct(
        #[Assert\Choice(callback: [PageStatus::class, 'values'])]
        public ?string $status = null,
    ) {
    }

    public function status(): ?PageStatus
    {
        return null === $this->status ? null : PageStatus::from($this->status);
    }
}
