<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog;

use App\Catalog\Application\Public\AttributeFilter;
use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Application\Public\GameChronicles;
use App\Catalog\Application\Public\GameLandingPages;
use App\Catalog\Application\Public\PublicCatalog;
use App\Catalog\Application\Public\PublicCatalogQueries;
use App\Catalog\Application\Public\PublicViewFactory;
use App\Catalog\Application\Public\ServerCriteria;
use App\Catalog\Application\Public\ServerLikesLookup;
use App\Catalog\Domain\Attribute\ServerAttributeResolver;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\Server;
use App\Media\Application\MediaUrls;
use App\Media\Domain\Model\MediaFile;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Cache\CacheEntry;
use App\Shared\Domain\Locale;
use App\Shared\Domain\LocalizedText;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class PublicCatalogCacheTest extends TestCase
{
    private const int DEFAULT_TTL = 3600;

    public function testEntryExpiresWhenNearestPlacementStartsOrEnds(): void
    {
        $cache = $this->catalogWith(new \DateTimeImmutable('2026-11-09 12:10:00'))[1];

        self::assertSame(600, $cache->ttl);
        self::assertSame([CatalogCacheTags::GAMES, CatalogCacheTags::game(1)], $cache->tags);
    }

    public function testDefaultTtlIsUpperBound(): void
    {
        self::assertSame(self::DEFAULT_TTL, $this->catalogWith(new \DateTimeImmutable('2026-11-20'))[1]->ttl);
        self::assertSame(self::DEFAULT_TTL, $this->catalogWith(null)[1]->ttl);
    }

    /**
     * @return array{PublicCatalog, RecordingCache}
     */
    private function catalogWith(?\DateTimeImmutable $nextChange): array
    {
        $now = new \DateTimeImmutable('2026-11-09 12:00:00');
        $game = new Game('lineage-2', new LocalizedText(['ru' => 'Lineage 2']), 0, true, $now);
        (new \ReflectionProperty(Game::class, 'id'))->setValue($game, 1);

        $queries = new class($game, $nextChange) implements PublicCatalogQueries {
            public function __construct(private Game $game, private ?\DateTimeImmutable $nextChange)
            {
            }

            public function activeGames(): array
            {
                return [$this->game];
            }

            public function findActiveGame(string $slug): Game
            {
                return $this->game;
            }

            public function activeGroups(Game $game): array
            {
                return [];
            }

            public function currentPlacements(Game $game, \DateTimeImmutable $now): array
            {
                return [];
            }

            public function findVisibleServer(int $id, \DateTimeImmutable $now): ?Server
            {
                return null;
            }

            public function searchVisibleServers(Game $game, \DateTimeImmutable $now, ServerCriteria $criteria, PageRequest $request): Page
            {
                return new Page([], 0, $request);
            }

            public function visibleServersOpeningFrom(Game $game, \DateTimeImmutable $now, \DateTimeImmutable $fromDate): array
            {
                return [];
            }

            public function countVisibleServers(Game $game, \DateTimeImmutable $now, ?AttributeFilter $filter = null): int
            {
                return 0;
            }

            public function visibleAttributeValues(Game $game, \DateTimeImmutable $now): array
            {
                return [];
            }

            public function lastVisibleServerChange(Game $game, \DateTimeImmutable $now, ?AttributeFilter $filter = null): ?\DateTimeImmutable
            {
                return null;
            }

            public function templates(Game $game): array
            {
                return [];
            }

            public function nextVisibilityChange(Game $game, \DateTimeImmutable $now): ?\DateTimeImmutable
            {
                return $this->nextChange;
            }
        };

        $cache = new RecordingCache();
        $views = new PublicViewFactory(new ServerAttributeResolver(), new class implements MediaUrls {
            public function url(MediaFile $file): string
            {
                return 'https://cdn.test/'.$file->path();
            }
        }, 'ru');
        $likes = new class implements ServerLikesLookup {
            public function likedServerIds(int $userId, array $serverIds): array
            {
                throw new \LogicException('Guests do not look up likes.');
            }
        };
        $catalog = new PublicCatalog($queries, $views, $likes, new GameChronicles($queries, $views), new GameLandingPages($queries), $cache, new MockClock($now), self::DEFAULT_TTL);
        $catalog->catalog('lineage-2', Locale::Ru, null);

        return [$catalog, $cache];
    }
}

final class RecordingCache implements Cache, CacheEntry
{
    public ?int $ttl = null;

    /** @var list<string> */
    public array $tags = [];

    public function get(string $key, callable $compute): mixed
    {
        return $compute($this);
    }

    public function invalidateTags(array $tags): void
    {
    }

    public function clear(): void
    {
    }

    public function tag(string ...$tags): void
    {
        $this->tags = array_values([...$this->tags, ...$tags]);
    }

    public function expiresAfter(int $seconds): void
    {
        $this->ttl = $seconds;
    }
}
