<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Application\Public\GameLandingPages;
use App\Catalog\Application\Public\PublicCatalogQueries;
use App\Catalog\Application\Public\PublicLandingCatalog;
use App\Catalog\Application\Public\PublicViewFactory;
use App\Catalog\Application\Public\View\PublicGame;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\RateGroup;
use App\Seo\Application\Public\View\PublicNewServersPage;
use App\Seo\Application\Public\View\PublicRateGroupPage;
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
 * Lineage 2 rate group pages and the openings page (T-122): catalog data together with the heading and the text stored
 * in the manual SEO of the page. The text is never generated: without it the page has none.
 */
final readonly class PublicLandingPageContents
{
    private Locale $mainLocale;

    public function __construct(
        private PublicCatalogQueries $catalog,
        private GameLandingPages $landing,
        private PublicLandingCatalog $landingCatalog,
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
     * @throws NotFound when the game is missing, inactive or has no such pages, or the group is unknown
     */
    public function rateGroupPage(string $slug, string $code, Locale $locale): PublicRateGroupPage
    {
        $group = RateGroup::tryFrom($code) ?? throw new NotFound('Rate group', $code);
        $key = \sprintf('seo.rate_group_page.%s.%s.%s', $slug, $group->value, $locale->value);

        return $this->cache->get($key, function (CacheEntry $entry) use ($slug, $group, $locale): PublicRateGroupPage {
            $game = $this->landingGame($slug);
            $now = $this->clock->now();
            $entry->tag(SeoCacheTags::SEO, CatalogCacheTags::GAMES, CatalogCacheTags::game($game->id()));
            $entry->expiresAfter(CacheLifetime::until($this->cacheTtl, $now, $this->catalog->nextVisibilityChange($game, $now)));

            $view = $this->views->rateGroup($group, $this->landing->countRateGroupServers($game, $group, $now), $locale);
            [$textTitle, $text] = $this->text(SeoEntry::key(SeoPageType::RateGroup, $game, null, $group->value), $locale);

            return new PublicRateGroupPage($this->views->game($game, $locale), $view->code, $view->name, $view->serversCount, $textTitle, $text);
        });
    }

    /**
     * @param int|null $userId the current user, for the "liked" flag of the servers
     *
     * @throws NotFound when the game is missing, inactive or has no such page
     */
    public function newServersPage(string $slug, Locale $locale, ?int $userId): PublicNewServersPage
    {
        $openings = $this->landingCatalog->openings($slug, $locale, $userId);

        /** @var array{PublicGame, ?string, ?string} $page */
        $page = $this->cache->get(\sprintf('seo.new_servers_page.%s.%s', $slug, $locale->value), function (CacheEntry $entry) use ($slug, $locale): array {
            $game = $this->landingGame($slug);
            $entry->tag(SeoCacheTags::SEO, CatalogCacheTags::GAMES, CatalogCacheTags::game($game->id()));
            $entry->expiresAfter($this->cacheTtl);

            return [$this->views->game($game, $locale), ...$this->text(SeoEntry::key(SeoPageType::NewServers, $game, null), $locale)];
        });

        return new PublicNewServersPage($page[0], $openings->today, $openings->serversCount, $openings->sections, $page[1], $page[2]);
    }

    /**
     * @return array{?string, ?string} heading and text; the heading is null without the text
     */
    private function text(string $pageKey, Locale $locale): array
    {
        $fields = $this->entries->findByPageKey($pageKey)?->fields();
        $text = $fields?->text?->resolve($locale, $this->mainLocale);

        return [null === $text ? null : $fields->textTitle?->resolve($locale, $this->mainLocale), $text];
    }

    private function landingGame(string $slug): Game
    {
        $game = $this->catalog->findActiveGame($slug) ?? throw new NotFound('Game', $slug);

        if (!$this->landing->supports($game)) {
            throw new NotFound('Game', $slug);
        }

        return $game;
    }
}
