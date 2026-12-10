<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Domain\Model\PlacementTerms;
use App\Catalog\Domain\Model\PlacementType;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PlacementTermsRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(callback: [PlacementType::class, 'values'])]
        public string $type,

        public \DateTimeImmutable $startsAt,

        public \DateTimeImmutable $expiresAt,

        #[Assert\Positive]
        public ?int $position = null,
    ) {
    }

    public function toTerms(): PlacementTerms
    {
        return new PlacementTerms(PlacementType::from($this->type), $this->position, $this->startsAt, $this->expiresAt);
    }
}
