<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Domain\Model\PlacementTerms;
use App\Catalog\Domain\Model\PlacementType;
use App\Shared\Presentation\Http\Serializer\ExistingDateDenormalizer;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PlacementTermsRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(callback: [PlacementType::class, 'values'])]
        public string $type,

        /**
         * Start of the placement.
         *
         * Rejected with 422 validation_failed (field starts_at): a date that does not exist, such as 2031-02-31
         * or month 13; a time zone offset that does not exist, with hours above 23 or minutes above 59, such as
         * +25:00 or +03:60; a time zone offset with seconds, such as +03:00:00; a text that cannot be read as a date,
         * such as abc or 2026-13-01. An empty value (null or "") gives the type error of the value.
         */
        // A null format opts in to the loose parser explicitly: the form sends milliseconds (.000Z), and a date
        // without an offset is accepted as UTC. Without it Symfony 8.1 deprecates them and 9.0 rejects them (T-144).
        #[Context(denormalizationContext: [ExistingDateDenormalizer::CONTEXT_KEY => true, DateTimeNormalizer::FORMAT_KEY => null])]
        public \DateTimeImmutable $startsAt,

        /**
         * End of the placement.
         *
         * Rejected with 422 validation_failed (field expires_at): a date that does not exist, such as 2031-02-31
         * or month 13; a time zone offset that does not exist, with hours above 23 or minutes above 59, such as
         * +25:00 or +03:60; a time zone offset with seconds, such as +03:00:00; a text that cannot be read as a date,
         * such as abc or 2026-13-01. An empty value (null or "") gives the type error of the value.
         */
        #[Context(denormalizationContext: [ExistingDateDenormalizer::CONTEXT_KEY => true, DateTimeNormalizer::FORMAT_KEY => null])]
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
