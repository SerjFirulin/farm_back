<?php

declare(strict_types=1);

namespace App\Seo\Presentation\Http\Public;

use App\Seo\Application\Public\PublicChroniclePages;
use App\Seo\Application\Public\View\PublicChroniclePage;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\RequestLocale;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Catalog')]
final class ChroniclePageController extends ApiController
{
    public function __construct(
        private readonly PublicChroniclePages $pages,
        private readonly RequestLocale $locale,
    ) {
    }

    /**
     * Chronicle page. Its servers: GET /games/{slug}/servers?chronicles={chronicle}&sort=likes_count&order=desc.
     */
    #[DataResponse(PublicChroniclePage::class, description: 'The text is plain, not HTML. 404 when the game is missing or inactive, or has no such chronicle (case-sensitive).')]
    #[Route(
        '/api/v1/games/{slug}/chronicles/{chronicle}',
        requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*', 'chronicle' => '[a-z0-9]+(?:[-_][a-z0-9]+)*'],
        methods: ['GET'],
        format: 'json',
    )]
    public function page(string $slug, string $chronicle): JsonResponse
    {
        return $this->data($this->pages->page($slug, $chronicle, $this->locale->current()));
    }
}
