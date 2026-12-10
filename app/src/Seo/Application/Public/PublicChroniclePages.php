<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Application\Public\GameChronicles;
use App\Catalog\Application\Public\PublicCatalogQueries;
use App\Catalog\Application\Public\PublicViewFactory;
use App\Seo\Application\Public\View\PublicChroniclePage;
use App\Seo\Application\SeoCacheTags;
use App\Seo\Domain\Model\SeoEntry;
use App\Seo\Domain\Model\SeoPageType;
use App\Seo\Domain\SeoEntryRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Cache\CacheEntry;
use App\Shared\Application\Cache\CacheLifetime;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Locale;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Chronicle pages: catalog data together with the text stored in the manual SEO of the page.
 */
final readonly class PublicChroniclePages
{
    private Locale $mainLocale;

    public function __construct(
        private PublicCatalogQueries $catalog,
        private GameChronicles $chronicles,
        private PublicViewFactory $views,
        private SeoEntryRepository $entries,
        private Cache $cache,
        private ClockInterface $clock,
        #[Autowire(param: 'app.catalog_cache_ttl')]
        private int $cacheTtl,
        #[Autowire(param: 'kernel.default_locale')]
        string $mainLocale,
    ) {
        $this->mainLocale = Locale::from($mainLocale);
    }

    /**
     * @param string $slug game slug in a valid format
     * @param string $code chronicle code in a valid format
     *
     * @throws NotFound when the game is missing or inactive, or has no such chronicle
     */
    public function page(string $slug, string $code, Locale $locale): PublicChroniclePage
    {
        $key = \sprintf('seo.chronicle_page.%s.%s.%s', $slug, $code, $locale->value);

        return $this->cache->get($key, function (CacheEntry $entry) use ($slug, $code, $locale): PublicChroniclePage {
            $game = $this->catalog->findActiveGame($slug) ?? throw new NotFound('Game', $slug);
            $chronicle = $this->chronicles->find($game, $code) ?? throw new NotFound('Chronicle', $code);
            $now = $this->clock->now();
            $entry->tag(SeoCacheTags::SEO, CatalogCacheTags::GAMES, CatalogCacheTags::game($game->id()));
            $entry->expiresAfter(CacheLifetime::until($this->cacheTtl, $now, $this->catalog->nextVisibilityChange($game, $now)));

            $view = $this->views->chronicle($chronicle, $this->chronicles->countVisibleServers($game, $chronicle, $now), $locale);
            $fields = $this->entries->findByPageKey(SeoEntry::key(SeoPageType::Chronicle, $game, $code))?->fields();
            $text = $fields?->text?->resolve($locale, $this->mainLocale);

            return new PublicChroniclePage(
                $this->views->game($game, $locale),
                $view->code,
                $view->name,
                $view->serversCount,
                null === $text ? null : $fields->textTitle?->resolve($locale, $this->mainLocale),
                $text,
            );
        });
    }
}
