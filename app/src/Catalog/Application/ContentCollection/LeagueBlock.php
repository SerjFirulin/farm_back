<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

/**
 * The league block of an answer of the AI service after LeagueBlockCheck (T-166, contract, 5.3): its form, the start
 * and its quote are checked; whether it is a new league and its description are decided against the card.
 */
final readonly class LeagueBlock
{
    public const string ANNOUNCE = 'announce';
    public const string LAUNCH = 'launch';
    public const string DATE_CHANGE = 'date_change';
    public const string NONE = 'none';

    public const array EVENTS = [self::ANNOUNCE, self::LAUNCH, self::DATE_CHANGE, self::NONE];

    /**
     * @param string|null                        $name            name of the league in the original
     * @param LeagueStart|null                   $start           null — no exact date and time with a time zone
     * @param array{ru: string, en: string}|null $cardDescription description for a new league, not checked yet
     */
    public function __construct(
        public string $event,
        public ?string $name,
        public ?LeagueStart $start,
        public ?array $cardDescription,
    ) {
    }

    public static function none(): self
    {
        return new self(self::NONE, null, null, null);
    }

    /**
     * Whether the block can change the card: an event of a league with an exact start.
     */
    public function hasStart(): bool
    {
        return self::NONE !== $this->event && null !== $this->name && null !== $this->start;
    }
}
