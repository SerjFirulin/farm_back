<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

use App\Catalog\Application\Public\View\PublicLandingPages;
use App\Catalog\Application\Public\View\PublicNewServersLink;
use App\Catalog\Application\Public\View\PublicOpenings;
use App\Catalog\Application\Public\View\PublicOpeningSection;
use App\Catalog\Application\Public\View\PublicRateGroup;
use App\Catalog\Application\Public\View\PublicServer;
use App\Catalog\Domain\Model\CatalogDay;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\RateGroup;
use App\Catalog\Domain\Model\Server;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Cache\CacheEntry;
use App\Shared\Application\Cache\CacheLifetime;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Locale;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Public read models of the rate group pages and the openings page (T-122), cached like the catalog: per language,
 * invalidated by catalog changes, expiring when the nearest placement starts or ends. Whatever depends on the Moscow
 * date also expires at the next 00:00 Moscow time. The "liked" flag is added after reading the cache.
 */
final readonly class PublicLandingCatalog
{
    public const int RATE_GROUP_PAGE_SIZE = 30;

    public function __construct(
        private PublicCatalogQueries $queries,
        private GameLandingPages $landing,
        private PublicViewFactory $views,
        private ServerLikesLookup $likes,
        private Cache $cache,
        private ClockInterface $clock,
        #[Autowire(param: 'app.catalog_cache_ttl')]
        private int $cacheTtl,
    ) {
    }

    /**
     * @throws NotFound when the game is missing or inactive
     */
    public function landingPages(string $slug, Locale $locale): PublicLandingPages
    {
        return $this->cache->get('catalog.landing_pages.'.$slug.'.'.$locale->value, function (CacheEntry $entry) use ($slug, $locale): PublicLandingPages {
            $game = $this->activeGame($slug);
            $now = $this->clock->now();
            $this->configureEntry($entry, $game, $now, true);

            if (!$this->landing->supports($game)) {
                return new PublicLandingPages([], null);
            }

            $groups = array_map(
                fn (RateGroup $group): PublicRateGroup => $this->views->rateGroup($group, $this->landing->countRateGroupServers($game, $group, $now), $locale),
                RateGroup::cases(),
            );

            return new PublicLandingPages($groups, new PublicNewServersLink(self::countServers($this->landing->openings($game, $now))));
        });
    }

    /**
     * Servers of a rate group page, RATE_GROUP_PAGE_SIZE per page.
     *
     * @param int $page from 1
     *
     * @return Page<PublicServer>
     *
     * @throws NotFound when the game is missing, inactive or has no such pages, the group is unknown,
     *                  or the page is after the last one (the first page of an empty group exists)
     */
    public function rateGroupServers(string $slug, string $code, int $page, Locale $locale, ?int $userId): Page
    {
        $group = RateGroup::tryFrom($code) ?? throw new NotFound('Rate group', $code);
        $request = new PageRequest($page, self::RATE_GROUP_PAGE_SIZE);
        $key = \sprintf('catalog.rate_group.%s.%s.%d.%s', $slug, $group->value, $page, $locale->value);

        $result = $this->cache->get($key, function (CacheEntry $entry) use ($slug, $group, $request, $locale): Page {
            $game = $this->landingGame($slug);
            $now = $this->clock->now();
            $this->configureEntry($entry, $game, $now, false);

            $servers = $this->landing->rateGroupServers($game, $group, $now, $request);

            return new Page(
                array_map(fn (Server $server): PublicServer => $this->views->server($server, $locale), $servers->items),
                $servers->total,
                $servers->request,
            );
        });

        if ($page > 1 && $result->request->offset() >= $result->total) {
            throw new NotFound('Rate group page', $page);
        }

        return new Page($this->withLiked($result->items, $userId), $result->total, $result->request);
    }

    /**
     * @throws NotFound when the game is missing, inactive or has no such page
     */
    public function openings(string $slug, Locale $locale, ?int $userId): PublicOpenings
    {
        $openings = $this->cache->get('catalog.openings.'.$slug.'.'.$locale->value, function (CacheEntry $entry) use ($slug, $locale): PublicOpenings {
            $game = $this->landingGame($slug);
            $now = $this->clock->now();
            $this->configureEntry($entry, $game, $now, true);

            $byCode = $this->landing->openings($game, $now);
            $sections = [];

            foreach ($byCode as $code => $servers) {
                $sections[] = new PublicOpeningSection($code, array_map(fn (Server $server): PublicServer => $this->views->server($server, $locale), $servers));
            }

            return new PublicOpenings(CatalogDay::date($now)->format('Y-m-d'), self::countServers($byCode), $sections);
        });

        if (null === $userId || 0 === $openings->serversCount) {
            return $openings;
        }

        $ids = [];

        foreach ($openings->sections as $section) {
            foreach ($section->servers as $server) {
                $ids[] = $server->id;
            }
        }

        $liked = array_flip($this->likes->likedServerIds($userId, array_values(array_unique($ids))));

        return new PublicOpenings(
            $openings->today,
            $openings->serversCount,
            array_map(static fn (PublicOpeningSection $section): PublicOpeningSection => $section->withServers(
                array_map(static fn (PublicServer $server): PublicServer => $server->withLiked(isset($liked[$server->id])), $section->servers),
            ), $openings->sections),
        );
    }

    /**
     * @param list<PublicServer> $servers
     *
     * @return list<PublicServer>
     */
    private function withLiked(array $servers, ?int $userId): array
    {
        if (null === $userId || [] === $servers) {
            return $servers;
        }

        $liked = array_flip($this->likes->likedServerIds($userId, array_map(static fn (PublicServer $server): int => $server->id, $servers)));

        return array_map(static fn (PublicServer $server): PublicServer => $server->withLiked(isset($liked[$server->id])), $servers);
    }

    /**
     * @param array<string, list<Server>> $sections
     */
    private static function countServers(array $sections): int
    {
        return array_sum(array_map(\count(...), $sections));
    }

    private function activeGame(string $slug): Game
    {
        return $this->queries->findActiveGame($slug) ?? throw new NotFound('Game', $slug);
    }

    private function landingGame(string $slug): Game
    {
        $game = $this->activeGame($slug);

        if (!$this->landing->supports($game)) {
            throw new NotFound('Game', $slug);
        }

        return $game;
    }

    private function configureEntry(CacheEntry $entry, Game $game, \DateTimeImmutable $now, bool $dependsOnDay): void
    {
        $entry->tag(CatalogCacheTags::GAMES, CatalogCacheTags::game($game->id()));
        $entry->expiresAfter(CacheLifetime::until(
            $this->cacheTtl,
            $now,
            $this->queries->nextVisibilityChange($game, $now),
            $dependsOnDay ? CatalogDay::nextStart($now) : null,
        ));
    }
}
