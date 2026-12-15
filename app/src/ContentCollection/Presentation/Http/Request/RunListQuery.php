<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Request;

use App\ContentCollection\Domain\Model\RunStatus;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RunListQuery
{
    public function __construct(
        #[Assert\Choice(callback: [RunStatus::class, 'values'])]
        public ?string $status = null,
    ) {
    }

    public function status(): ?RunStatus
    {
        return null === $this->status ? null : RunStatus::from($this->status);
    }
}
