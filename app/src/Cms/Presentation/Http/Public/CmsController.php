<?php

declare(strict_types=1);

namespace App\Cms\Presentation\Http\Public;

use App\Cms\Application\Public\PublicCms;
use App\Cms\Application\Public\View\PublicContentBlock;
use App\Cms\Application\Public\View\PublicPage;
use App\Cms\Application\Public\View\PublicPageLink;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\RequestLocale;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1', format: 'json')]
#[OA\Tag(name: 'CMS')]
final class CmsController extends ApiController
{
    public function __construct(
        private readonly PublicCms $cms,
        private readonly RequestLocale $locale,
    ) {
    }

    /**
     * Published pages in creation order, for links on the site.
     */
    #[DataResponse(PublicPageLink::class, isList: true)]
    #[Route('/pages', methods: ['GET'])]
    public function pages(): JsonResponse
    {
        return $this->data($this->cms->pages($this->locale->current()));
    }

    #[DataResponse(PublicPage::class)]
    #[Route('/pages/{slug}', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'], methods: ['GET'])]
    public function page(string $slug): JsonResponse
    {
        return $this->data($this->cms->page($slug, $this->locale->current()));
    }

    /**
     * All active blocks; the frontend picks them by code.
     *
     * A game description block "seo_game_…" is listed only while its game exists and is active.
     */
    #[DataResponse(PublicContentBlock::class, isList: true)]
    #[Route('/content-blocks', methods: ['GET'])]
    public function blocks(): JsonResponse
    {
        return $this->data($this->cms->blocks($this->locale->current()));
    }
}
