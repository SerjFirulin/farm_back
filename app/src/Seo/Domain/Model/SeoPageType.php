<?php

declare(strict_types=1);

namespace App\Seo\Domain\Model;

/**
 * Indexable site pages. Server pages do not exist; filtered catalog URLs are not indexed separately,
 * a chronicle has its own page. Lineage 2 also has rate group pages and the openings page (T-122).
 */
enum SeoPageType: string
{
    case Home = 'home';
    case News = 'news';
    case Game = 'game';
    case Chronicle = 'chronicle';
    case RateGroup = 'rate_group';
    case NewServers = 'new_servers';

    /**
     * Pages of one game: the entry needs the game.
     */
    public function hasGame(): bool
    {
        return \in_array($this, [self::Game, self::Chronicle, self::RateGroup, self::NewServers], true);
    }

    /**
     * Pages with a heading and a plain text under the server list.
     */
    public function hasText(): bool
    {
        return \in_array($this, [self::Chronicle, self::RateGroup, self::NewServers], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
