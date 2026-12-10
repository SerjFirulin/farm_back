<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Domain\Model\PlacementStatus;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PlacementListQuery
{
    public function __construct(
        #[Assert\Positive]
        public ?int $serverId = null,

        #[Assert\Positive]
        public ?int $groupId = null,

        #[Assert\Choice(callback: [PlacementStatus::class, 'values'])]
        public ?string $status = null,
    ) {
    }

    public function status(): ?PlacementStatus
    {
        return null === $this->status ? null : PlacementStatus::from($this->status);
    }
}
