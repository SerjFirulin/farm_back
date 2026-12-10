<?php

declare(strict_types=1);

namespace App\Seo\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Media\Application\MediaUrls;
use App\Seo\Application\Admin\SeoAdministration;
use App\Seo\Domain\Model\SeoEntry;
use App\Seo\Presentation\Http\Request\SeoEntryRequest;
use App\Seo\Presentation\Http\Request\SeoListQuery;
use App\Seo\Presentation\Http\Response\SeoEntryView;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\OpenApi\ListResponse;
use App\Shared\Presentation\Http\Request\PaginationQuery;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Manual SEO per page. To see the result in a language use the public GET /api/v1/seo with Accept-Language.
 */
#[Route('/api/v1/admin/seo', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
#[OA\Tag(name: 'Admin: SEO')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class SeoAdminController extends ApiController
{
    public function __construct(
        private readonly SeoAdministration $seo,
        private readonly MediaUrls $media,
    ) {
    }

    #[ListResponse(SeoEntryView::class)]
    #[Route('', methods: ['GET'])]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] SeoListQuery $query = new SeoListQuery(),
    ): JsonResponse {
        return $this->paginated($this->seo->list($pagination->toPageRequest(), $query->pageType()), $this->view(...));
    }

    /**
     * Creates or replaces the SEO of the page given in the body.
     */
    #[DataResponse(SeoEntryView::class, description: '422 invalid_seo_page when game_id, chronicle or the text does not match the page; 422 unknown_chronicle when the game has no such chronicle.')]
    #[Route('', methods: ['PUT'])]
    public function save(#[MapRequestPayload] SeoEntryRequest $request): JsonResponse
    {
        return $this->data($this->view($this->seo->save($request->pageType(), $request->gameId, $request->chronicle, $request->toData())));
    }

    #[DataResponse(SeoEntryView::class)]
    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->data($this->view($this->seo->get($id)));
    }

    /**
     * The page goes back to generated SEO.
     */
    #[OA\Response(response: 204, description: 'Deleted; the page goes back to generated SEO.')]
    #[Route('/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id): Response
    {
        $this->seo->delete($id);

        return $this->noContent();
    }

    private function view(SeoEntry $entry): SeoEntryView
    {
        return SeoEntryView::fromEntry($entry, $this->media);
    }
}
