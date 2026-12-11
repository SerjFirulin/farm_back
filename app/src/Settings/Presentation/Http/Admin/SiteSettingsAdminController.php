<?php

declare(strict_types=1);

namespace App\Settings\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Media\Application\MediaUrls;
use App\Settings\Application\CacheAdministration;
use App\Settings\Application\SiteSettingsService;
use App\Settings\Domain\Model\SiteSettings;
use App\Settings\Presentation\Http\Request\CacheClearRequest;
use App\Settings\Presentation\Http\Request\SiteSettingsRequest;
use App\Settings\Presentation\Http\Response\SiteSettingsView;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_ADMINISTRATOR)]
#[OA\Tag(name: 'Admin: Settings')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class SiteSettingsAdminController extends ApiController
{
    /**
     * @param list<string> $languages
     */
    public function __construct(
        private readonly SiteSettingsService $settings,
        private readonly CacheAdministration $cache,
        private readonly MediaUrls $media,
        #[Autowire(param: 'kernel.default_locale')]
        private readonly string $mainLanguage,
        #[Autowire(param: 'kernel.enabled_locales')]
        private readonly array $languages,
    ) {
    }

    /**
     * Languages are read-only: they are fixed in the application configuration.
     */
    #[DataResponse(SiteSettingsView::class)]
    #[Route('/settings', methods: ['GET'])]
    public function show(): JsonResponse
    {
        return $this->data($this->view($this->settings->current()));
    }

    /**
     * Replaces all settings: a field that is not sent is cleared, including og_image_id.
     */
    #[DataResponse(SiteSettingsView::class, description: '422 invalid_site_url, unsupported_og_image_type (not JPEG or PNG); 404 unknown og_image_id.')]
    #[Route('/settings', methods: ['PUT'])]
    public function update(#[MapRequestPayload] SiteSettingsRequest $request): JsonResponse
    {
        return $this->data($this->view($this->settings->update($request->toData())));
    }

    /**
     * Clears the public cache of one game ({"game_id": 1}) or of the whole site ({}).
     */
    #[OA\Response(response: 204, description: 'Cache cleared.')]
    #[Route('/cache/clear', methods: ['POST'])]
    public function clearCache(#[MapRequestPayload] CacheClearRequest $request = new CacheClearRequest()): Response
    {
        $this->cache->clear($request->gameId);

        return $this->noContent();
    }

    private function view(SiteSettings $settings): SiteSettingsView
    {
        return SiteSettingsView::fromSettings($settings, $this->media, $this->mainLanguage, $this->languages);
    }
}
