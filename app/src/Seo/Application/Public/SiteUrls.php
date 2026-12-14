<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

use App\Seo\Domain\Model\SeoPageType;
use App\Shared\Domain\Locale;

/**
 * Frontend page addresses (agreed scheme: language in the path):
 * {site}/{locale}, {site}/{locale}/news, {site}/{locale}/news/{id}, {site}/{locale}/games/{slug},
 * {site}/{locale}/games/{slug}/{chronicle}, {site}/{locale}/games/{slug}/rates/{group}, {site}/{locale}/games/{slug}/new-servers,
 * {site}/{locale}/pages/{slug},
 * {site}/{locale}/forgot-password, {site}/{locale}/reset-password.
 */
final class SiteUrls
{
    public const string FORGOT_PASSWORD_PATH = '/forgot-password';

    public const string RESET_PASSWORD_PATH = '/reset-password';

    /**
     * @param string $path page path without the language, from pagePath(), chroniclePath() or newsItemPath()
     */
    public static function url(string $siteUrl, Locale $locale, string $path): string
    {
        return $siteUrl.'/'.$locale->value.$path;
    }

    /**
     * @param int $listPage page of the news list; the first one has no number in the address
     */
    public static function pagePath(SeoPageType $pageType, ?string $gameSlug, int $listPage = 1): string
    {
        return match ($pageType) {
            SeoPageType::Home => '',
            SeoPageType::News => 1 === $listPage ? '/news' : '/news?page='.$listPage,
            SeoPageType::Game => '/games/'.($gameSlug ?? throw new \LogicException('Game page needs a slug.')),
            SeoPageType::Chronicle => throw new \LogicException('Use chroniclePath().'),
            SeoPageType::RateGroup => throw new \LogicException('Use rateGroupPath().'),
            SeoPageType::NewServers => throw new \LogicException('Use newServersPath().'),
        };
    }

    /**
     * @param int $listPage page of the server list; the first one has no number in the address
     */
    public static function rateGroupPath(string $gameSlug, string $rateGroup, int $listPage = 1): string
    {
        $path = '/games/'.$gameSlug.'/rates/'.$rateGroup;

        return 1 === $listPage ? $path : $path.'?page='.$listPage;
    }

    public static function newServersPath(string $gameSlug): string
    {
        return '/games/'.$gameSlug.'/new-servers';
    }

    /**
     * @param int $listPage page of the server list; the first one has no number in the address
     */
    public static function chroniclePath(string $gameSlug, string $chronicle, int $listPage = 1): string
    {
        $path = '/games/'.$gameSlug.'/'.$chronicle;

        return 1 === $listPage ? $path : $path.'?page='.$listPage;
    }

    public static function staticPagePath(string $slug): string
    {
        return '/pages/'.$slug;
    }

    public static function newsItemPath(int $newsId): string
    {
        return '/news/'.$newsId;
    }
}
