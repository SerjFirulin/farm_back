<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

/**
 * The start of a league as the record gives it and in Moscow time, converted by the code from the time zone of the
 * record with its daylight saving time on that date (T-166, document analyst, 4.2).
 */
final readonly class LeagueStart
{
    public const string MOSCOW = 'Europe/Moscow';

    public string $moscowDate;

    public string $moscowTime;

    /**
     * @param string             $date     Y-m-d as in the record
     * @param string             $time     H:i as in the record
     * @param string             $timezone IANA zone of the record
     * @param \DateTimeImmutable $moment   the start
     */
    public function __construct(
        public string $date,
        public string $time,
        public string $timezone,
        public string $quote,
        public \DateTimeImmutable $moment,
    ) {
        $moscow = $moment->setTimezone(new \DateTimeZone(self::MOSCOW));
        $this->moscowDate = $moscow->format('Y-m-d');
        $this->moscowTime = $moscow->format('H:i');
    }

    /**
     * "Y-m-d H:i" in Moscow time, for comparisons with the card.
     */
    public function moscowMoment(): string
    {
        return $this->moscowDate.' '.$this->moscowTime;
    }
}
