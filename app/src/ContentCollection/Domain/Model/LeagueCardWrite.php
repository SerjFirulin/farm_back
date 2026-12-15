<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * What the section "leagues" wrote into a league card the last time (T-166, document analyst, 4.4, 4.5).
 * A value of the card that differs from it, or any value of a card the section never wrote, was entered by hand;
 * the time of the write limits the changes of a card to one in 24 hours. Dry runs never write here.
 */
class LeagueCardWrite
{
    public const int MIN_HOURS_BETWEEN_CHANGES = 24;

    private ?int $id = null;

    /** @var array<string, string>|null */
    private ?array $description;

    /**
     * @param int                        $serverId    the card
     * @param string                     $openingDate Y-m-d
     * @param string                     $openingTime H:i, Moscow time
     * @param array<string, string>|null $description locale => text written, null when the section kept the description
     */
    public function __construct(
        private int $serverId,
        private string $openingDate,
        private string $openingTime,
        ?array $description,
        private \DateTimeImmutable $writtenAt,
    ) {
        if ($serverId <= 0) {
            throw new \InvalidArgumentException('Invalid card of a league card write.');
        }

        $this->description = $description;
    }

    /**
     * @param array<string, string>|null $description
     */
    public function rewrite(string $openingDate, string $openingTime, ?array $description, \DateTimeImmutable $now): void
    {
        $this->openingDate = $openingDate;
        $this->openingTime = $openingTime;
        $this->description = $description;
        $this->writtenAt = $now;
    }

    /**
     * Whether the opening moment of the card is the one the section wrote.
     */
    public function wroteOpening(?string $openingDate, ?string $openingTime): bool
    {
        return $this->openingDate === $openingDate && $this->openingTime === $openingTime;
    }

    public function isRecent(\DateTimeImmutable $now): bool
    {
        return $this->writtenAt > $now->sub(new \DateInterval(\sprintf('PT%dH', self::MIN_HOURS_BETWEEN_CHANGES)));
    }

    public function serverId(): int
    {
        return $this->serverId;
    }

    public function openingDate(): string
    {
        return $this->openingDate;
    }

    public function openingTime(): string
    {
        return $this->openingTime;
    }

    /**
     * @return array<string, string>|null
     */
    public function description(): ?array
    {
        return $this->description;
    }

    public function writtenAt(): \DateTimeImmutable
    {
        return $this->writtenAt;
    }
}
