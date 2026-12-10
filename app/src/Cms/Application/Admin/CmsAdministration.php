<?php

declare(strict_types=1);

namespace App\Cms\Application\Admin;

use App\Cms\Application\CmsCacheTags;
use App\Cms\Domain\ContentBlockRepository;
use App\Cms\Domain\Model\ContentBlock;
use App\Cms\Domain\Model\Page;
use App\Cms\Domain\Model\PageStatus;
use App\Cms\Domain\PageRepository;
use App\Media\Application\MediaLibrary;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Pagination\Page as ResultPage;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

final readonly class CmsAdministration
{
    public function __construct(
        private PageRepository $pages,
        private ContentBlockRepository $blocks,
        private MediaLibrary $media,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    public function createPage(PageData $data): Page
    {
        $page = new Page($data->slug, $data->title, $data->content, $data->status, $this->clock->now());
        $this->pages->save($page);
        $this->cache->invalidateTags([CmsCacheTags::CMS]);

        return $page;
    }

    public function updatePage(int $id, PageData $data): Page
    {
        $page = $this->page($id);
        $page->update($data->slug, $data->title, $data->content, $data->status, $this->clock->now());
        $this->pages->save($page);
        $this->cache->invalidateTags([CmsCacheTags::CMS]);

        return $page;
    }

    public function deletePage(int $id): void
    {
        $this->pages->remove($this->page($id));
        $this->cache->invalidateTags([CmsCacheTags::CMS]);
    }

    public function page(int $id): Page
    {
        return $this->pages->findById($id) ?? throw new NotFound('Page', $id);
    }

    /**
     * @return ResultPage<Page>
     */
    public function pages(PageRequest $request, ?PageStatus $status): ResultPage
    {
        return $this->pages->paginate($request, $status);
    }

    public function createBlock(ContentBlockData $data): ContentBlock
    {
        $block = new ContentBlock(
            $data->code,
            $data->title,
            $data->content,
            $this->media->find($data->imageId),
            $data->position,
            $data->active,
            $this->clock->now(),
        );
        $this->blocks->save($block);
        $this->cache->invalidateTags([CmsCacheTags::CMS]);

        return $block;
    }

    public function updateBlock(int $id, ContentBlockData $data): ContentBlock
    {
        $block = $this->block($id);
        $block->update(
            $data->code,
            $data->title,
            $data->content,
            $this->media->find($data->imageId),
            $data->position,
            $data->active,
            $this->clock->now(),
        );
        $this->blocks->save($block);
        $this->cache->invalidateTags([CmsCacheTags::CMS]);

        return $block;
    }

    public function deleteBlock(int $id): void
    {
        $this->blocks->remove($this->block($id));
        $this->cache->invalidateTags([CmsCacheTags::CMS]);
    }

    public function block(int $id): ContentBlock
    {
        return $this->blocks->findById($id) ?? throw new NotFound('Content block', $id);
    }

    /**
     * @return ResultPage<ContentBlock>
     */
    public function blocks(PageRequest $request): ResultPage
    {
        return $this->blocks->paginate($request);
    }
}
