<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Domain\Model\PlacementTerms;
use App\Catalog\Domain\Model\PlacementType;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PlacementTermsRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(callback: [PlacementType::class, 'values'])]
        public string $type,

        // A null format opts in to the loose parser explicitly: the form sends milliseconds (.000Z), and a date
        // without an offset is accepted as UTC. Without it Symfony 8.1 deprecates them and 9.0 rejects them (T-144).
        #[Context(denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => null])]
        public \DateTimeImmutable $startsAt,

        #[Context(denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => null])]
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
