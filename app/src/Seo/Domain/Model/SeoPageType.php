<?php

declare(strict_types=1);

namespace App\Seo\Domain\Model;

/**
 * Indexable site pages. Server pages do not exist; filtered catalog URLs are not indexed separately,
 * a chronicle has its own page.
 */
enum SeoPageType: string
{
    case Home = 'home';
    case News = 'news';
    case Game = 'game';
    case Chronicle = 'chronicle';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
