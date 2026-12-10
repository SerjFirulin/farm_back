<?php

declare(strict_types=1);

namespace App\News\Presentation\Http\Request;

use App\News\Domain\Model\NewsStatus;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class NewsListQuery
{
    public function __construct(
        #[Assert\Choice(callback: [NewsStatus::class, 'values'])]
        public ?string $status = null,
    ) {
    }

    public function status(): ?NewsStatus
    {
        return null === $this->status ? null : NewsStatus::from($this->status);
    }
}
