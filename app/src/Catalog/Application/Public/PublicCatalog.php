<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

use App\Catalog\Application\Public\View\Catalog;
use App\Catalog\Application\Public\View\CatalogEntry;
use App\Catalog\Application\Public\View\CatalogGroup;
use App\Catalog\Application\Public\View\PublicChronicle;
use App\Catalog\Application\Public\View\PublicFilter;
use App\Catalog\Application\Public\View\PublicGame;
use App\Catalog\Application\Public\View\PublicServer;
use App\Catalog\Domain\Model\AttributeType;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\Server;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Cache\CacheEntry;
use App\Shared\Application\Cache\CacheLifetime;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\Locale;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Public catalog read models. Results are cached per language and invalidated by catalog changes in the
 * administration panel; entries also expire when the nearest placement of the game starts or ends.
 * The cache is shared by all users: servers are cached with liked = false, and the "liked" flag of the current
 * user is added after reading the cache with one lookup per response.
 */
final readonly class PublicCatalog
{
    public function __construct(
        private PublicCatalogQueries $queries,
        private PublicViewFactory $views,
        private ServerLikesLookup $likes,
        private GameChronicles $chronicles,
        private GameLandingPages $landing,
        private Cache $cache,
        private ClockInterface $clock,
        #[Autowire(param: 'app.catalog_cache_ttl')]
        private int $cacheTtl,
    ) {
    }

    /**
     * @return list<PublicGame>
     */
    public function games(Locale $locale): array
    {
        return $this->cache->get('catalog.games.'.$locale->value, function (CacheEntry $entry) use ($locale): array {
            $entry->tag(CatalogCacheTags::GAMES);
            $entry->expiresAfter($this->cacheTtl);

            return array_map(fn (Game $game): PublicGame => $this->views->game($game, $locale), $this->queries->activeGames());
        });
    }

    public function game(string $slug, Locale $locale): PublicGame
    {
        return $this->cache->get('catalog.game.'.$slug.'.'.$locale->value, function (CacheEntry $entry) use ($slug, $locale): PublicGame {
            $entry->tag(CatalogCacheTags::GAMES);
            $entry->expiresAfter($this->cacheTtl);

            return $this->views->game($this->activeGame($slug), $locale);
        });
    }

    /**
     * Game page: active groups in page order, each with its currently placed servers.
     */
    public function catalog(string $slug, Locale $locale, ?int $userId): Catalog
    {
        $catalog = $this->cache->get('catalog.page.v2.'.$slug.'.'.$locale->value, function (CacheEntry $entry) use ($slug, $locale): Catalog {
            $game = $this->activeGame($slug);
            $now = $this->clock->now();
            $this->configureGameEntry($entry, $game, $now);

            $entriesByGroup = [];

            foreach ($this->queries->currentPlacements($game, $now) as $placement) {
                $entriesByGroup[$placement->group()->id()][] = new CatalogEntry(
                    $placement->terms()->type->value,
                    $placement->terms()->position,
                    $this->views->server($placement->server(), $locale),
                );
            }

            $groups = [];

            foreach ($this->queries->activeGroups($game) as $group) {
                $entries = $entriesByGroup[$group->id()] ?? [];

                if (null !== $group->serversLimit()) {
                    $entries = \array_slice($entries, 0, $group->serversLimit());
                }

                $groups[] = $this->views->group($group, $entries, $locale);
            }

            return new Catalog($this->views->game($game, $locale), $this->queries->countVisibleServers($game, $now), $groups);
        });

        if (null === $userId) {
            return $catalog;
        }

        $serverIds = [];

        foreach ($catalog->groups as $group) {
            foreach ($group->servers as $catalogEntry) {
                $serverIds[] = $catalogEntry->server->id;
            }
        }

        if ([] === $serverIds) {
            return $catalog;
        }

        $liked = array_flip($this->likes->likedServerIds($userId, array_values(array_unique($serverIds))));

        return new Catalog(
            $catalog->game,
            $catalog->serversTotal,
            array_map(static fn (CatalogGroup $group): CatalogGroup => new CatalogGroup(
                $group->id,
                $group->code,
                $group->title,
                $group->displayMode,
                array_map(static fn (CatalogEntry $catalogEntry): CatalogEntry => new CatalogEntry(
                    $catalogEntry->placementType,
                    $catalogEntry->position,
                    $catalogEntry->server->withLiked(isset($liked[$catalogEntry->server->id])),
                ), $group->servers),
            ), $catalog->groups),
        );
    }

    /**
     * Filters that tell the visible servers of the game apart, see {@see VisibleFilters}. Server search still accepts
     * every option of the templates, so links to an option that has lost its servers keep working.
     * Options of the "rates" filter of a game with rate group pages carry their group (T-160).
     *
     * @return list<PublicFilter>
     */
    public function filters(string $slug, Locale $locale): array
    {
        return $this->cache->get('catalog.filters.v3.'.$slug.'.'.$locale->value, function (CacheEntry $entry) use ($slug, $locale): array {
            $game = $this->activeGame($slug);
            $now = $this->clock->now();
            $this->configureGameEntry($entry, $game, $now);

            $definitions = VisibleFilters::narrow(
                $this->views->filterDefinitions($this->queries->templates($game)),
                $this->queries->visibleAttributeValues($game, $now),
            );

            return $this->views->filters($definitions, $locale, $this->landing->supports($game));
        });
    }

    /**
     * Chronicles that have visible servers, in the order of template options.
     *
     * @return list<PublicChronicle>
     */
    public function chronicles(string $slug, Locale $locale): array
    {
        return $this->cache->get('catalog.chronicles.'.$slug.'.'.$locale->value, function (CacheEntry $entry) use ($slug, $locale): array {
            $game = $this->activeGame($slug);
            $now = $this->clock->now();
            $this->configureGameEntry($entry, $game, $now);

            $chronicles = [];

            foreach ($this->chronicles->all($game) as $chronicle) {
                $serversCount = $this->chronicles->countVisibleServers($game, $chronicle, $now);

                if ($serversCount > 0) {
                    $chronicles[] = $this->views->chronicle($chronicle, $serversCount, $locale);
                }
            }

            return $chronicles;
        });
    }

    /**
     * @param array<string, string> $rawFilters GET parameter => comma-separated values
     *
     * @return Page<PublicServer>
     *
     * @throws DomainRuleViolation for unknown filters or values
     */
    public function servers(
        string $slug,
        Locale $locale,
        ?string $search,
        ServerSort $sort,
        bool $descending,
        array $rawFilters,
        PageRequest $request,
        ?int $userId,
    ): Page {
        ksort($rawFilters);
        $key = \sprintf(
            'catalog.servers.%s.%s.%s',
            $slug,
            $locale->value,
            sha1(serialize([$search, $sort->value, $descending, $rawFilters, $request->page, $request->perPage])),
        );

        $page = $this->cache->get($key, function (CacheEntry $entry) use ($slug, $locale, $search, $sort, $descending, $rawFilters, $request): Page {
            $game = $this->activeGame($slug);
            $now = $this->clock->now();
            $criteria = new ServerCriteria($search, $sort, $descending, $this->parseFilters($game, $rawFilters));
            $this->configureGameEntry($entry, $game, $now);

            $page = $this->queries->searchVisibleServers($game, $now, $criteria, $request);

            return new Page(
                array_map(fn (Server $server): PublicServer => $this->views->server($server, $locale), $page->items),
                $page->total,
                $page->request,
            );
        });

        if (null === $userId || [] === $page->items) {
            return $page;
        }

        $liked = array_flip($this->likes->likedServerIds($userId, array_map(static fn (PublicServer $server): int => $server->id, $page->items)));

        return new Page(
            array_map(static fn (PublicServer $server): PublicServer => $server->withLiked(isset($liked[$server->id])), $page->items),
            $page->total,
            $page->request,
        );
    }

    /**
     * @param array<string, string> $rawFilters
     *
     * @return list<AttributeFilter>
     */
    private function parseFilters(Game $game, array $rawFilters): array
    {
        $definitions = $this->views->filterDefinitions($this->queries->templates($game));
        $filters = [];
        $violations = [];

        foreach ($rawFilters as $key => $raw) {
            $definition = $definitions[$key] ?? null;

            if (null === $definition) {
                $violations[] = ['field' => $key, 'message' => 'Unknown filter.'];

                continue;
            }

            $type = $definition['field']->type;
            $values = [];

            foreach (array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)), static fn (string $value): bool => '' !== $value))) as $value) {
                if (AttributeType::Boolean === $type) {
                    if ('true' !== $value && 'false' !== $value) {
                        $violations[] = ['field' => $key, 'message' => 'Value must be "true" or "false".'];

                        continue 2;
                    }

                    $values[] = 'true' === $value;

                    continue;
                }

                if (!\array_key_exists($value, $definition['options'])) {
                    $violations[] = ['field' => $key, 'message' => \sprintf('Unknown value "%s".', $value)];

                    continue 2;
                }

                $values[] = $value;
            }

            if ([] === $values) {
                $violations[] = ['field' => $key, 'message' => 'Filter value must not be empty.'];

                continue;
            }

            $filters[] = new AttributeFilter($key, $type, $values);
        }

        if ([] !== $violations) {
            throw new DomainRuleViolation('invalid_filters', 'Catalog filters are invalid.', $violations);
        }

        return $filters;
    }

    private function activeGame(string $slug): Game
    {
        return $this->queries->findActiveGame($slug) ?? throw new NotFound('Game', $slug);
    }

    private function configureGameEntry(CacheEntry $entry, Game $game, \DateTimeImmutable $now): void
    {
        $entry->tag(CatalogCacheTags::GAMES, CatalogCacheTags::game($game->id()));
        $entry->expiresAfter(CacheLifetime::until($this->cacheTtl, $now, $this->queries->nextVisibilityChange($game, $now)));
    }
}
