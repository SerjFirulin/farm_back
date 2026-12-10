<?php

declare(strict_types=1);

namespace App\Catalog\Application\Admin;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Domain\AttributeTemplateRepository;
use App\Catalog\Domain\Model\AttributeTemplate;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Servers store only values; labels, order and options come from the template when shown,
 * so template changes are visible in the catalog immediately.
 */
final readonly class AttributeTemplateAdministration
{
    public function __construct(
        private AttributeTemplateRepository $templates,
        private GameAdministration $games,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    public function create(int $gameId, AttributeTemplateData $data): AttributeTemplate
    {
        $template = new AttributeTemplate($this->games->get($gameId), $data->name, $data->description, $data->fields, $this->clock->now());
        $this->templates->save($template);
        $this->cache->invalidateTags([CatalogCacheTags::game($gameId)]);

        return $template;
    }

    public function update(int $id, AttributeTemplateData $data): AttributeTemplate
    {
        $template = $this->get($id);
        $template->update($data->name, $data->description, $data->fields, $this->clock->now());
        $this->templates->save($template);
        $this->cache->invalidateTags([CatalogCacheTags::game($template->game()->id())]);

        return $template;
    }

    public function delete(int $id): void
    {
        $template = $this->get($id);
        $gameId = $template->game()->id();
        $this->templates->remove($template);
        $this->cache->invalidateTags([CatalogCacheTags::game($gameId)]);
    }

    public function get(int $id): AttributeTemplate
    {
        return $this->templates->findById($id) ?? throw new NotFound('Attribute template', $id);
    }

    /**
     * @return Page<AttributeTemplate>
     */
    public function list(PageRequest $request, ?int $gameId): Page
    {
        return $this->templates->paginate($request, $gameId);
    }
}
