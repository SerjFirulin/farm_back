<?php

declare(strict_types=1);

namespace App\Cms\Application\Public;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Application\Public\PublicCatalogQueries;
use App\Catalog\Domain\Model\Game;
use App\Cms\Application\CmsCacheTags;
use App\Cms\Application\Public\View\PublicContentBlock;
use App\Cms\Application\Public\View\PublicPage;
use App\Cms\Application\Public\View\PublicPageLink;
use App\Cms\Domain\ContentBlockRepository;
use App\Cms\Domain\Model\ContentBlock;
use App\Cms\Domain\Model\Page;
use App\Cms\Domain\PageRepository;
use App\Media\Application\MediaUrls;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Cache\CacheEntry;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Application\Html\RichTextSanitizer;
use App\Shared\Domain\Locale;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Published pages and active content blocks in the request language, cached until the CMS changes.
 */
final readonly class PublicCms
{
    private Locale $mainLocale;

    public function __construct(
        private PageRepository $pages,
        private ContentBlockRepository $blocks,
        private PublicCatalogQueries $catalog,
        private MediaUrls $media,
        private RichTextSanitizer $richText,
        private Cache $cache,
        #[Autowire(param: 'app.catalog_cache_ttl')]
        private int $cacheTtl,
        #[Autowire(param: 'kernel.default_locale')]
        string $mainLocale,
    ) {
        $this->mainLocale = Locale::from($mainLocale);
    }

    public function page(string $slug, Locale $locale): PublicPage
    {
        return $this->cache->get('cms.page.'.$slug.'.'.$locale->value, function (CacheEntry $entry) use ($slug, $locale): PublicPage {
            $page = $this->pages->findPublishedBySlug($slug) ?? throw new NotFound('Page', $slug);
            $entry->tag(CmsCacheTags::CMS);
            $entry->expiresAfter($this->cacheTtl);

            return new PublicPage(
                $page->slug(),
                $page->title()->resolve($locale, $this->mainLocale),
                $this->richText->sanitize($page->content()->resolve($locale, $this->mainLocale)),
                $page->updatedAt(),
            );
        });
    }

    /**
     * @return list<PublicPageLink>
     */
    public function pages(Locale $locale): array
    {
        return $this->cache->get('cms.pages.'.$locale->value, function (CacheEntry $entry) use ($locale): array {
            $entry->tag(CmsCacheTags::CMS);
            $entry->expiresAfter($this->cacheTtl);

            return array_map(
                fn (Page $page): PublicPageLink => new PublicPageLink($page->slug(), $page->title()->resolve($locale, $this->mainLocale)),
                $this->pages->published(),
            );
        });
    }

    /**
     * A game description block ("seo_game_…") is left out unless its game is active: a hidden game has no page (T-138).
     *
     * @return list<PublicContentBlock>
     */
    public function blocks(Locale $locale): array
    {
        return $this->cache->get('cms.blocks.'.$locale->value, function (CacheEntry $entry) use ($locale): array {
            $entry->tag(CmsCacheTags::CMS, CatalogCacheTags::GAMES);
            $entry->expiresAfter($this->cacheTtl);

            $activeGameCodes = array_flip(array_map(static fn (Game $game): string => GameDescriptions::blockCode($game->slug()), $this->catalog->activeGames()));
            $visible = array_filter(
                $this->blocks->active(),
                static fn (ContentBlock $block): bool => !GameDescriptions::isGameBlockCode($block->code()) || isset($activeGameCodes[$block->code()]),
            );

            return array_values(array_map(fn (ContentBlock $block): PublicContentBlock => $this->block($block, $locale), $visible));
        });
    }

    private function block(ContentBlock $block, Locale $locale): PublicContentBlock
    {
        $content = $block->content()?->resolve($locale, $this->mainLocale);

        return new PublicContentBlock(
            $block->code(),
            $block->title()?->resolve($locale, $this->mainLocale),
            null === $content ? null : $this->richText->sanitize($content),
            null === $block->image() ? null : $this->media->url($block->image()),
            $block->position(),
        );
    }
}
