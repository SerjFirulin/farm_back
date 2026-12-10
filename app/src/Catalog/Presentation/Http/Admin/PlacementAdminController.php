<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Catalog\Application\Admin\PlacementAdministration;
use App\Catalog\Presentation\Http\Request\PlacementListQuery;
use App\Catalog\Presentation\Http\Request\PlacementTargetRequest;
use App\Catalog\Presentation\Http\Request\PlacementTermsRequest;
use App\Catalog\Presentation\Http\Response\PlacementView;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\CombinedRequestBody;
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
 * Placements are never deleted: disabling keeps them in the history.
 */
#[Route('/api/v1/admin/placements', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
#[OA\Tag(name: 'Admin: Placements')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class PlacementAdminController extends ApiController
{
    public function __construct(
        private readonly PlacementAdministration $placements,
    ) {
    }

    #[ListResponse(PlacementView::class)]
    #[Route('', methods: ['GET'])]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] PlacementListQuery $query = new PlacementListQuery(),
    ): JsonResponse {
        return $this->paginated(
            $this->placements->list($pagination->toPageRequest(), $query->serverId, $query->groupId, $query->status()),
            PlacementView::fromPlacement(...),
        );
    }

    #[CombinedRequestBody(PlacementTargetRequest::class, PlacementTermsRequest::class)]
    #[DataResponse(PlacementView::class, 201, 'Created. 409 active_placement_exists; 422 premium_position_required, placement_expired, group_game_mismatch.')]
    #[Route('', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] PlacementTargetRequest $target,
        #[MapRequestPayload] PlacementTermsRequest $terms,
    ): JsonResponse {
        return $this->data(
            PlacementView::fromPlacement($this->placements->create($target->serverId, $target->groupId, $terms->toTerms())),
            Response::HTTP_CREATED,
        );
    }

    #[DataResponse(PlacementView::class)]
    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->data(PlacementView::fromPlacement($this->placements->get($id)));
    }

    #[DataResponse(PlacementView::class)]
    #[Route('/{id<\d+>}', methods: ['PUT'])]
    public function changeTerms(int $id, #[MapRequestPayload] PlacementTermsRequest $terms): JsonResponse
    {
        return $this->data(PlacementView::fromPlacement($this->placements->changeTerms($id, $terms->toTerms())));
    }

    #[DataResponse(PlacementView::class)]
    #[Route('/{id<\d+>}/disable', methods: ['POST'])]
    public function disable(int $id): JsonResponse
    {
        return $this->data(PlacementView::fromPlacement($this->placements->disable($id)));
    }

    #[DataResponse(PlacementView::class, description: '422 placement_expired, 409 active_placement_exists.')]
    #[Route('/{id<\d+>}/enable', methods: ['POST'])]
    public function enable(int $id): JsonResponse
    {
        return $this->data(PlacementView::fromPlacement($this->placements->enable($id)));
    }
}
