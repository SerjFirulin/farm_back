<?php

declare(strict_types=1);

namespace App\Catalog\Application\Admin;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Domain\Attribute\ServerAttributesBuilder;
use App\Catalog\Domain\Model\Server;
use App\Catalog\Domain\ServerRepository;
use App\Media\Application\MediaLibrary;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Servers are not deleted: an administrator deactivates them with the is_active flag.
 */
final readonly class ServerAdministration
{
    public function __construct(
        private ServerRepository $servers,
        private GameAdministration $games,
        private AttributeTemplateAdministration $templates,
        private ServerAttributesBuilder $attributesBuilder,
        private MediaLibrary $media,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    public function create(int $gameId, ServerData $data): Server
    {
        $game = $this->games->get($gameId);
        $template = null === $data->templateId ? null : $this->templates->get($data->templateId);
        $attributes = $this->attributesBuilder->build($template, $data->attributes, $data->customAttributes);

        $now = $this->clock->now();
        $server = new Server($game, $template, $data->profile, $attributes, $data->active, $now);
        $server->changeLogo($this->media->find($data->logoId), $now);
        if (null !== $data->vip) {
            $server->changeVip($data->vip, $now);
        }
        $this->servers->save($server);
        $this->cache->invalidateTags([CatalogCacheTags::game($gameId)]);

        return $server;
    }

    public function update(int $id, ServerData $data): Server
    {
        $server = $this->get($id);
        $template = null === $data->templateId ? null : $this->templates->get($data->templateId);
        $attributes = $this->attributesBuilder->build($template, $data->attributes, $data->customAttributes);

        $now = $this->clock->now();
        $server->update($template, $data->profile, $attributes, $data->active, $now);
        $server->changeLogo($this->media->find($data->logoId), $now);
        if (null !== $data->vip) {
            $server->changeVip($data->vip, $now);
        }
        $this->servers->save($server);
        $this->cache->invalidateTags([CatalogCacheTags::game($server->game()->id())]);

        return $server;
    }

    /**
     * Replaces only the logo; the profile, attributes, activity and VIP mark stay as they are.
     */
    public function changeLogo(int $id, int $logoId): Server
    {
        $server = $this->get($id);
        $server->changeLogo($this->media->get($logoId), $this->clock->now());
        $this->servers->save($server);
        $this->cache->invalidateTags([CatalogCacheTags::game($server->game()->id())]);

        return $server;
    }

    public function get(int $id): Server
    {
        return $this->servers->findById($id) ?? throw new NotFound('Server', $id);
    }

    /**
     * @return Page<Server>
     */
    public function list(PageRequest $request, ?int $gameId, ?string $search): Page
    {
        return $this->servers->paginate($request, $gameId, $search);
    }
}
