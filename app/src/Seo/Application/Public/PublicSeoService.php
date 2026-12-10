<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Application\Public\PublicCatalogQueries;
use App\Catalog\Domain\Model\Game;
use App\Media\Application\MediaUrls;
use App\News\Application\NewsCacheTags;
use App\News\Application\Public\PublicNewsQueries;
use App\News\Domain\Model\News;
use App\Seo\Application\Public\View\PublicSeo;
use App\Seo\Application\SeoCacheTags;
use App\Seo\Domain\Model\SeoEntry;
use App\Seo\Domain\Model\SeoFields;
use App\Seo\Domain\Model\SeoPageType;
use App\Seo\Domain\SeoEntryRepository;
use App\Settings\Application\SiteSettingsService;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Cache\CacheEntry;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Locale;
use App\Shared\Domain\LocalizedText;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * SEO for the frontend. Manual values from the administration panel win; otherwise values are generated:
 * - meta title: game "{game} — {site name}", other pages the default meta title, otherwise the site name;
 * - meta description: the default meta description; h1: game name, home page the site name;
 * - Open Graph: falls back to the meta values, the image to the game logo;
 * - canonical and hreflang: page URLs built from the site URL; robots: "index,follow".
 *
 * A single news keeps its manual SEO in the news itself; empty values are built by NewsSeoGenerator.
 */
final readonly class PublicSeoService
{
    private const string DEFAULT_ROBOTS = 'index,follow';

    private Locale $mainLocale;

    /**
     * @param list<string> $enabledLocales
     */
    public function __construct(
        private SeoEntryRepository $entries,
        private SiteSettingsService $settings,
        private PublicCatalogQueries $catalog,
        private PublicNewsQueries $news,
        private NewsSeoGenerator $newsSeoGenerator,
        private MediaUrls $media,
        private Cache $cache,
        private ClockInterface $clock,
        #[Autowire(param: 'app.catalog_cache_ttl')]
        private int $cacheTtl,
        #[Autowire(param: 'kernel.default_locale')]
        string $mainLocale,
        #[Autowire(param: 'kernel.enabled_locales')]
        private array $enabledLocales,
    ) {
        $this->mainLocale = Locale::from($mainLocale);
    }

    /**
     * @throws NotFound when the game does not exist or is inactive
     */
    public function seo(SeoPageType $pageType, ?string $gameSlug, Locale $locale): PublicSeo
    {
        $key = \sprintf('seo.%s.%s.%s', $pageType->value, $gameSlug ?? '-', $locale->value);

        return $this->cache->get($key, function (CacheEntry $entry) use ($pageType, $gameSlug, $locale): PublicSeo {
            $entry->tag(SeoCacheTags::SEO, SiteSettingsService::CACHE_TAG, CatalogCacheTags::GAMES);
            $entry->expiresAfter($this->cacheTtl);

            $game = null;

            if (SeoPageType::Game === $pageType) {
                $game = $this->catalog->findActiveGame($gameSlug ?? '') ?? throw new NotFound('Game', $gameSlug ?? '');
            }

            return $this->resolve($pageType, $game, $locale);
        });
    }

    /**
     * @throws NotFound when the news does not exist or is not published
     */
    public function newsItemSeo(int $newsId, Locale $locale): PublicSeo
    {
        return $this->cache->get(\sprintf('seo.news_item.%d.%s', $newsId, $locale->value), function (CacheEntry $entry) use ($newsId, $locale): PublicSeo {
            $entry->tag(NewsCacheTags::NEWS, SiteSettingsService::CACHE_TAG);
            $entry->expiresAfter($this->cacheTtl);

            $news = $this->news->findPublished($newsId, $this->clock->now()) ?? throw new NotFound('News', $newsId);
            $siteUrl = $this->settings->current()->siteUrl();
            $path = SiteUrls::newsItemPath($newsId);
            $manual = $news->seo();
            $generated = $this->generatedNewsSeo($news, $locale);
            $metaTitle = $manual->metaTitle?->in($locale) ?? $generated->title;
            $metaDescription = $manual->metaDescription?->in($locale) ?? $generated->description;

            return new PublicSeo(
                $metaTitle,
                $metaDescription,
                $manual->metaKeywords?->in($locale) ?? $generated->keywords,
                $news->title()->resolve($locale, $this->mainLocale),
                null === $siteUrl ? null : SiteUrls::url($siteUrl, $locale, $path),
                self::DEFAULT_ROBOTS,
                $metaTitle,
                $metaDescription,
                null === $news->image() ? null : $this->media->url($news->image()),
                null === $siteUrl ? [] : $this->alternates($siteUrl, $path),
            );
        });
    }

    /**
     * sitemap.xml with every indexable page in every language and hreflang alternates.
     *
     * @throws NotFound when the site URL is not configured
     */
    public function sitemap(): string
    {
        return $this->cache->get('seo.sitemap', function (CacheEntry $entry): string {
            $now = $this->clock->now();
            $entry->tag(SeoCacheTags::SEO, SiteSettingsService::CACHE_TAG, CatalogCacheTags::GAMES, NewsCacheTags::NEWS);

            $ttl = $this->cacheTtl;
            $nextPublication = $this->news->nextPublication($now);

            if (null !== $nextPublication) {
                $ttl = max(1, min($ttl, $nextPublication->getTimestamp() - $now->getTimestamp()));
            }

            $entry->expiresAfter($ttl);

            $siteUrl = $this->settings->current()->siteUrl() ?? throw new NotFound('Site URL setting', 'site_url');
            $pages = [
                [SiteUrls::pagePath(SeoPageType::Home, null), null],
                [SiteUrls::pagePath(SeoPageType::News, null), null],
            ];

            foreach ($this->catalog->activeGames() as $game) {
                $pages[] = [SiteUrls::pagePath(SeoPageType::Game, $game->slug()), $game->updatedAt()];
            }

            foreach ($this->news->publishedForSitemap($now) as $news) {
                $pages[] = [SiteUrls::newsItemPath($news['id']), $news['updatedAt']];
            }

            $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";

            foreach ($pages as [$path, $lastModified]) {
                foreach ($this->locales() as $locale) {
                    $xml .= "  <url>\n    <loc>".self::escape(SiteUrls::url($siteUrl, $locale, $path))."</loc>\n";

                    if ($lastModified instanceof \DateTimeImmutable) {
                        $xml .= '    <lastmod>'.$lastModified->format('Y-m-d')."</lastmod>\n";
                    }

                    foreach ($this->alternates($siteUrl, $path) as $alternate) {
                        $xml .= \sprintf(
                            "    <xhtml:link rel=\"alternate\" hreflang=\"%s\" href=\"%s\"/>\n",
                            self::escape($alternate['hreflang']),
                            self::escape($alternate['url']),
                        );
                    }

                    $xml .= "  </url>\n";
                }
            }

            return $xml.'</urlset>'."\n";
        });
    }

    /**
     * The robots.txt set in the settings, or a generated one allowing everything and pointing to the sitemap.
     */
    public function robots(): string
    {
        $settings = $this->settings->current();

        if (null !== $settings->robotsTxt()) {
            return $settings->robotsTxt();
        }

        $robots = "User-agent: *\nAllow: /\n";

        return null === $settings->siteUrl() ? $robots : $robots."\nSitemap: ".$settings->siteUrl()."/sitemap.xml\n";
    }

    /**
     * A news without a translated title or text is shown in the main language, so its SEO is built in that language too.
     */
    private function generatedNewsSeo(News $news, Locale $locale): GeneratedNewsSeo
    {
        $isTranslated = null !== $news->title()->in($locale) && null !== $news->content()->in($locale);
        $source = $isTranslated ? $locale : $this->mainLocale;

        return $this->newsSeoGenerator->generate(
            $news->title()->resolve($source, $this->mainLocale),
            $news->shortDescription()?->in($source),
            $news->content()->resolve($source, $this->mainLocale),
            $source,
        );
    }

    private function resolve(SeoPageType $pageType, ?Game $game, Locale $locale): PublicSeo
    {
        $settings = $this->settings->current();
        $manual = $this->entries->findByPageKey(SeoEntry::key($pageType, $game))?->fields()
            ?? new SeoFields(null, null, null, null, null, null, null, null, null);

        $siteName = $this->text($settings->siteName(), $locale);
        $gameName = null === $game ? null : $this->text($game->name(), $locale);

        $generatedTitle = match (true) {
            null !== $gameName => null === $siteName ? $gameName : $gameName.' — '.$siteName,
            default => $this->text($settings->defaultMetaTitle(), $locale) ?? $siteName,
        };
        $generatedH1 = $gameName ?? (SeoPageType::Home === $pageType ? $siteName : null);

        $metaTitle = $this->text($manual->metaTitle, $locale) ?? $generatedTitle;
        $metaDescription = $this->text($manual->metaDescription, $locale) ?? $this->text($settings->defaultMetaDescription(), $locale);
        $ogImage = $manual->ogImage ?? $game?->logo();

        $siteUrl = $settings->siteUrl();
        $path = SiteUrls::pagePath($pageType, $game?->slug());

        return new PublicSeo(
            $metaTitle,
            $metaDescription,
            $this->text($manual->metaKeywords, $locale),
            $this->text($manual->h1, $locale) ?? $generatedH1,
            $manual->canonicalUrl ?? (null === $siteUrl ? null : SiteUrls::url($siteUrl, $locale, $path)),
            $manual->robots ?? self::DEFAULT_ROBOTS,
            $this->text($manual->ogTitle, $locale) ?? $metaTitle,
            $this->text($manual->ogDescription, $locale) ?? $metaDescription,
            null === $ogImage ? null : $this->media->url($ogImage),
            null === $siteUrl ? [] : $this->alternates($siteUrl, $path),
        );
    }

    /**
     * @return list<array{hreflang: string, url: string}>
     */
    private function alternates(string $siteUrl, string $path): array
    {
        $alternates = [];

        foreach ($this->locales() as $locale) {
            $alternates[] = ['hreflang' => $locale->value, 'url' => SiteUrls::url($siteUrl, $locale, $path)];
        }

        $alternates[] = ['hreflang' => 'x-default', 'url' => SiteUrls::url($siteUrl, $this->mainLocale, $path)];

        return $alternates;
    }

    /**
     * @return list<Locale>
     */
    private function locales(): array
    {
        return array_map(Locale::from(...), $this->enabledLocales);
    }

    private function text(?LocalizedText $text, Locale $locale): ?string
    {
        return $text?->resolve($locale, $this->mainLocale);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, \ENT_XML1 | \ENT_QUOTES, 'UTF-8');
    }
}
