<?php

declare(strict_types=1);

namespace App\News\Application\Public;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Application\Public\PublicCatalogQueries;
use App\Catalog\Application\Public\PublicViewFactory;
use App\Catalog\Application\Public\View\PublicGame;
use App\Catalog\Domain\Model\Game;
use App\Media\Application\MediaUrls;
use App\News\Application\NewsCacheTags;
use App\News\Application\Public\View\PublicNewsItem;
use App\News\Application\Public\View\PublicNewsListItem;
use App\News\Domain\Model\News;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Cache\CacheEntry;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Application\Html\RichTextSanitizer;
use App\Shared\Domain\Locale;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Public news list (without the text) and single news (with the text). Both are cached per language for everyone; the "liked" flag of the
 * current user is added to the cached data with a separate lookup.
 */
final readonly class PublicNews
{
    /** Upper bound of the ?game= parameter (contract T-118 §2.4). */
    public const int GAME_SLUG_MAX_LENGTH = 100;

    private Locale $mainLocale;

    public function __construct(
        private PublicNewsQueries $queries,
        private NewsLikesLookup $likes,
        private MediaUrls $media,
        private PublicViewFactory $views,
        private PublicCatalogQueries $catalog,
        private RichTextSanitizer $richText,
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
     * @param string|null $gameSlug only the news of this game
     *
     * @return Page<PublicNewsListItem>
     *
     * @throws NotFound when the game does not exist, is switched off or the slug is malformed
     */
    public function list(Locale $locale, PageRequest $request, ?int $userId, ?string $gameSlug = null): Page
    {
        // The slug goes into the cache key, which forbids characters such as ":" and "/" and limits its length; such a game cannot exist.
        if (null !== $gameSlug && (\strlen($gameSlug) > self::GAME_SLUG_MAX_LENGTH || 1 !== preg_match(Game::SLUG_PATTERN, $gameSlug))) {
            throw new NotFound('Game', $gameSlug);
        }

        $key = \sprintf('news.list.v5.%s.%d.%d', $locale->value, $request->page, $request->perPage);

        if (null !== $gameSlug) {
            $key = \sprintf('news.game_list.%s.%s.%d.%d', $gameSlug, $locale->value, $request->page, $request->perPage);
        }

        $page = $this->cache->get($key, function (CacheEntry $entry) use ($locale, $request, $gameSlug): Page {
            $now = $this->clock->now();
            $entry->tag(NewsCacheTags::NEWS);
            $game = null;

            if (null !== $gameSlug) {
                $entry->tag(CatalogCacheTags::GAMES);
                $game = $this->catalog->findActiveGame($gameSlug) ?? throw new NotFound('Game', $gameSlug);
            }

            $ttl = $this->cacheTtl;
            $nextPublication = $this->queries->nextPublication($now);

            if (null !== $nextPublication) {
                $ttl = max(1, min($ttl, $nextPublication->getTimestamp() - $now->getTimestamp()));
            }

            $entry->expiresAfter($ttl);
            $published = $this->queries->published($now, $request, $game);

            return new Page(array_map(fn (News $news): PublicNewsListItem => $this->listItem($news, $locale), $published->items), $published->total, $published->request);
        });

        if (null === $userId || [] === $page->items) {
            return $page;
        }

        $liked = array_flip($this->likes->likedNewsIds($userId, array_map(static fn (PublicNewsListItem $item): int => $item->id, $page->items)));

        return new Page(
            array_map(static fn (PublicNewsListItem $item): PublicNewsListItem => $item->withLiked(isset($liked[$item->id])), $page->items),
            $page->total,
            $page->request,
        );
    }

    /**
     * @throws NotFound when the news does not exist or is not published
     */
    public function get(int $id, Locale $locale, ?int $userId): PublicNewsItem
    {
        $item = $this->cache->get(\sprintf('news.item.v3.%d.%s', $id, $locale->value), function (CacheEntry $entry) use ($id, $locale): PublicNewsItem {
            $entry->tag(NewsCacheTags::NEWS);
            $entry->expiresAfter($this->cacheTtl);

            $news = $this->queries->findPublished($id, $this->clock->now()) ?? throw new NotFound('News', $id);

            return $this->item($news, $locale);
        });

        if (null === $userId) {
            return $item;
        }

        return $item->withLiked([] !== $this->likes->likedNewsIds($userId, [$id]));
    }

    private function item(News $news, Locale $locale): PublicNewsItem
    {
        return new PublicNewsItem(
            $news->id(),
            $news->title()->resolve($locale, $this->mainLocale),
            $news->shortDescription()?->resolve($locale, $this->mainLocale),
            $this->richText->sanitize($news->content()->resolve($locale, $this->mainLocale)),
            null === $news->image() ? null : $this->media->url($news->image()),
            $news->likesCount(),
            $news->publishedAt() ?? throw new \LogicException('Published news has a publication date.'),
            $news->modifiedAt() ?? throw new \LogicException('Published news has a modification date.'),
            $this->game($news, $locale),
            $news->sourceUrl(),
            false,
        );
    }

    private function game(News $news, Locale $locale): ?PublicGame
    {
        $game = $news->game();

        if (null === $game || !$game->isActive()) {
            return null;
        }

        return $this->views->game($game, $locale);
    }

    private function listItem(News $news, Locale $locale): PublicNewsListItem
    {
        return new PublicNewsListItem(
            $news->id(),
            $news->title()->resolve($locale, $this->mainLocale),
            $news->shortDescription()?->resolve($locale, $this->mainLocale),
            null === $news->image() ? null : $this->media->url($news->image()),
            $news->likesCount(),
            $news->publishedAt() ?? throw new \LogicException('Published news has a publication date.'),
            $news->modifiedAt() ?? throw new \LogicException('Published news has a modification date.'),
            $this->game($news, $locale),
            false,
        );
    }
}
