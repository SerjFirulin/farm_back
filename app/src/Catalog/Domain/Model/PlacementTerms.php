<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

use App\Shared\Domain\Exception\DomainRuleViolation;

/**
 * Display terms of one placement: its type, premium position and lifetime.
 */
final readonly class PlacementTerms
{
    public function __construct(
        public PlacementType $type,
        public ?int $position,
        public \DateTimeImmutable $startsAt,
        public \DateTimeImmutable $expiresAt,
    ) {
        if (PlacementType::Premium === $type && (null === $position || $position < 1)) {
            throw new DomainRuleViolation('premium_position_required', 'Premium placement requires a position greater than 0.');
        }

        if (PlacementType::Standard === $type && null !== $position) {
            throw new DomainRuleViolation('standard_position_not_allowed', 'Standard placements are ordered by the sort mode of the group and cannot have a position.');
        }

        if ($expiresAt <= $startsAt) {
            throw new DomainRuleViolation('invalid_placement_term', 'Expiration date must be later than the start date.');
        }
    }
}
