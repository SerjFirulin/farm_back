<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\SeasonCards;

/**
 * Outcome of one run. In the preview "created" is what would be done, in the execute mode what was done.
 */
final readonly class SeasonCardsImportReport
{
    /**
     * @param list<string> $created   slugs of the games that got the group, the card and its placement
     * @param list<string> $unchanged slugs of the games that already have the group: nothing is touched there
     */
    public function __construct(
        public bool $executed,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $expiresAt,
        public array $created,
        public array $unchanged,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'created_at' => $this->createdAt->format(\DATE_ATOM),
            'executed' => $this->executed,
            'placement_expires_at' => $this->expiresAt->format(\DATE_ATOM),
            'created' => $this->created,
            'unchanged' => $this->unchanged,
        ];
    }
}
