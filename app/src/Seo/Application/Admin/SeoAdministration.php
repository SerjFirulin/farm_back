<?php

declare(strict_types=1);

namespace App\Seo\Application\Admin;

use App\Catalog\Application\Admin\GameAdministration;
use App\Media\Application\MediaLibrary;
use App\Seo\Application\SeoCacheTags;
use App\Seo\Domain\Model\SeoEntry;
use App\Seo\Domain\Model\SeoFields;
use App\Seo\Domain\Model\SeoPageType;
use App\Seo\Domain\SeoEntryRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

final readonly class SeoAdministration
{
    public function __construct(
        private SeoEntryRepository $entries,
        private GameAdministration $games,
        private MediaLibrary $media,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Creates or replaces the manual SEO of a page.
     */
    public function save(SeoPageType $pageType, ?int $gameId, SeoFieldsData $data): SeoEntry
    {
        $game = null === $gameId ? null : $this->games->get($gameId);
        $fields = new SeoFields(
            $data->metaTitle,
            $data->metaDescription,
            $data->metaKeywords,
            $data->h1,
            $data->ogTitle,
            $data->ogDescription,
            $this->media->find($data->ogImageId),
            $data->canonicalUrl,
            $data->robots,
        );
        $now = $this->clock->now();

        $entry = $this->entries->findByPageKey(SeoEntry::key($pageType, $game));

        if (null === $entry) {
            $entry = new SeoEntry($pageType, $game, $fields, $now);
        } else {
            $entry->change($fields, $now);
        }

        $this->entries->save($entry);
        $this->cache->invalidateTags([SeoCacheTags::SEO]);

        return $entry;
    }

    /**
     * The page goes back to generated SEO.
     */
    public function delete(int $id): void
    {
        $this->entries->remove($this->get($id));
        $this->cache->invalidateTags([SeoCacheTags::SEO]);
    }

    public function get(int $id): SeoEntry
    {
        return $this->entries->findById($id) ?? throw new NotFound('SEO entry', $id);
    }

    /**
     * @return Page<SeoEntry>
     */
    public function list(PageRequest $request, ?SeoPageType $pageType): Page
    {
        return $this->entries->paginate($request, $pageType);
    }
}
