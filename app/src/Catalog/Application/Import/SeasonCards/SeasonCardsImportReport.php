<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\SeasonCards;

/**
 * Outcome of one run. In the preview "created" and "image_updated" are what would be done, in the execute mode what was done.
 */
final readonly class SeasonCardsImportReport
{
    /**
     * @param list<string> $created      slugs of the games that got the group, the card and its placement
     * @param list<string> $imageUpdated slugs of the games whose existing card got the picture of the data file
     * @param list<string> $unchanged    slugs of the games that already have the group and where nothing is changed
     * @param list<string> $withoutCard  slugs of the games whose group has no single server with an active placement, so
     *                                   the picture is not set (only with the image update)
     */
    public function __construct(
        public bool $executed,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $expiresAt,
        public array $created,
        public array $imageUpdated,
        public array $unchanged,
        public array $withoutCard,
    ) {
    }

    public function changed(): bool
    {
        return [] !== $this->created || [] !== $this->imageUpdated;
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
            'image_updated' => $this->imageUpdated,
            'unchanged' => $this->unchanged,
            'without_card' => $this->withoutCard,
        ];
    }
}
