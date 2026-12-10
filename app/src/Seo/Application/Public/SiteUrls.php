<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

use App\Seo\Domain\Model\SeoPageType;
use App\Shared\Domain\Locale;

/**
 * Frontend page addresses (agreed scheme: language in the path):
 * {site}/{locale}, {site}/{locale}/news, {site}/{locale}/news/{id}, {site}/{locale}/games/{slug}.
 */
final class SiteUrls
{
    /**
     * @param string $path page path without the language, from pagePath() or newsItemPath()
     */
    public static function url(string $siteUrl, Locale $locale, string $path): string
    {
        return $siteUrl.'/'.$locale->value.$path;
    }

    public static function pagePath(SeoPageType $pageType, ?string $gameSlug): string
    {
        return match ($pageType) {
            SeoPageType::Home => '',
            SeoPageType::News => '/news',
            SeoPageType::Game => '/games/'.($gameSlug ?? throw new \LogicException('Game page needs a slug.')),
        };
    }

    public static function newsItemPath(int $newsId): string
    {
        return '/news/'.$newsId;
    }
}
