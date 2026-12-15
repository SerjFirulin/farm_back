<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Feed;

/**
 * The only sources the sections "news" and "leagues" read (T-166, document analyst, 2.1; project/content-sources.json):
 * their terms allow automatic reading. Addresses are constants of the code, never taken from data.
 */
enum SourceFeed: string
{
    case PathOfExile2 = 'steam_poe2';
    case Diablo4 = 'steam_diablo4';
    case LastEpoch = 'steam_last_epoch';
    case CounterStrike2 = 'steam_cs2';
    case Lineage2 = 'telegram_lineage2';

    public const string TELEGRAM_CHANNEL = 'Lineage2Russia';

    /**
     * Name of the feed in warnings on the admin screen.
     */
    public function title(): string
    {
        return match ($this) {
            self::PathOfExile2 => 'Path of Exile 2 (Steam)',
            self::Diablo4 => 'Diablo IV (Steam)',
            self::LastEpoch => 'Last Epoch (Steam)',
            self::CounterStrike2 => 'Counter-Strike 2 (Steam)',
            self::Lineage2 => 'Lineage 2 (Telegram)',
        };
    }

    /**
     * Game of the catalog the records of the feed belong to; set by the code, not by the AI service.
     */
    public function gameSlug(): string
    {
        return match ($this) {
            self::PathOfExile2 => 'poe2',
            self::Diablo4 => 'diablo-4',
            self::LastEpoch => 'last-epoch',
            self::CounterStrike2 => 'cs2',
            self::Lineage2 => 'lineage-2',
        };
    }

    /**
     * Name of the game of the feed, for the records on the admin screen and the request to the AI service.
     */
    public function gameName(): string
    {
        return match ($this) {
            self::PathOfExile2 => 'Path of Exile 2',
            self::Diablo4 => 'Diablo IV',
            self::LastEpoch => 'Last Epoch',
            self::CounterStrike2 => 'Counter-Strike 2',
            self::Lineage2 => 'Lineage 2',
        };
    }

    public function steamAppId(): ?int
    {
        return match ($this) {
            self::PathOfExile2 => 2694490,
            self::Diablo4 => 2344520,
            self::LastEpoch => 899770,
            self::CounterStrike2 => 730,
            self::Lineage2 => null,
        };
    }

    public function url(): string
    {
        $appId = $this->steamAppId();

        return null === $appId
            ? 'https://t.me/s/'.self::TELEGRAM_CHANNEL
            : \sprintf('https://store.steampowered.com/feeds/news/app/%d/', $appId);
    }

    /**
     * Path of the feed on the feed stub of the stand (contract, 7.2).
     */
    public function stubPath(): string
    {
        $appId = $this->steamAppId();

        return null === $appId ? '/telegram/'.self::TELEGRAM_CHANNEL.'.html' : \sprintf('/steam/%d.xml', $appId);
    }

    /**
     * Address of a record built by the code (document analyst, 2.1): only the number of the record comes from the feed.
     */
    public function recordUrl(string $number): string
    {
        if (1 !== preg_match('/^\d{1,20}$/D', $number)) {
            throw new \InvalidArgumentException('The number of a record must be digits.');
        }

        $appId = $this->steamAppId();

        return null === $appId
            ? \sprintf('https://t.me/%s/%s', self::TELEGRAM_CHANNEL, $number)
            : \sprintf('https://store.steampowered.com/news/app/%d/view/%s', $appId, $number);
    }
}
