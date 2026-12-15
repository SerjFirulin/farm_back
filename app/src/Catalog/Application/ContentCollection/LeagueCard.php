<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\Shared\Domain\LocalizedText;

/**
 * The current league or season card of a game as the sections of content collection see it (T-166, document analyst, 3.2, 4.1).
 */
final readonly class LeagueCard
{
    /**
     * @param string|null $openingDate Y-m-d
     * @param string|null $openingTime H:i, Moscow time
     * @param bool        $active      the card and its group are switched on by the administrator
     * @param bool        $placed      the card has a current active placement, so the site shows it
     */
    public function __construct(
        public int $serverId,
        public int $gameId,
        public string $gameSlug,
        public ?string $openingDate,
        public ?string $openingTime,
        public ?LocalizedText $description,
        public bool $active,
        public bool $placed,
    ) {
    }

    /**
     * The card after a write of the section "leagues".
     */
    public function with(string $openingDate, string $openingTime, ?LocalizedText $description): self
    {
        return new self($this->serverId, $this->gameId, $this->gameSlug, $openingDate, $openingTime, $description, $this->active, $this->placed);
    }

    /**
     * Opening moment for comparisons, "Y-m-d H:i"; a card without a time opens at the start of its day.
     */
    public function openingMoment(): ?string
    {
        return null === $this->openingDate ? null : $this->openingDate.' '.($this->openingTime ?? '00:00');
    }
}
