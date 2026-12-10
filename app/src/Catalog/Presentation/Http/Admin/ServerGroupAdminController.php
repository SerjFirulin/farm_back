<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Catalog\Application\Admin\ServerGroupAdministration;
use App\Catalog\Presentation\Http\Request\GameFilterQuery;
use App\Catalog\Presentation\Http\Request\GameReference;
use App\Catalog\Presentation\Http\Request\ServerGroupRequest;
use App\Catalog\Presentation\Http\Response\ServerGroupView;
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

#[Route('/api/v1/admin/server-groups', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
#[OA\Tag(name: 'Admin: Server groups')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class ServerGroupAdminController extends ApiController
{
    public function __construct(
        private readonly ServerGroupAdministration $groups,
    ) {
    }

    #[ListResponse(ServerGroupView::class)]
    #[Route('', methods: ['GET'])]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] GameFilterQuery $query = new GameFilterQuery(),
    ): JsonResponse {
        return $this->paginated($this->groups->list($pagination->toPageRequest(), $query->gameId), ServerGroupView::fromGroup(...));
    }

    #[CombinedRequestBody(GameReference::class, ServerGroupRequest::class)]
    #[DataResponse(ServerGroupView::class, 201, 'Created. 409 group_code_taken.')]
    #[Route('', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] GameReference $game,
        #[MapRequestPayload] ServerGroupRequest $request,
    ): JsonResponse {
        return $this->data(ServerGroupView::fromGroup($this->groups->create($game->gameId, $request->toData())), Response::HTTP_CREATED);
    }

    #[DataResponse(ServerGroupView::class)]
    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->data(ServerGroupView::fromGroup($this->groups->get($id)));
    }

    #[DataResponse(ServerGroupView::class)]
    #[Route('/{id<\d+>}', methods: ['PUT'])]
    public function update(int $id, #[MapRequestPayload] ServerGroupRequest $request): JsonResponse
    {
        return $this->data(ServerGroupView::fromGroup($this->groups->update($id, $request->toData())));
    }

    #[OA\Response(response: 204, description: 'Deleted. 409 group_has_placements.')]
    #[Route('/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id): Response
    {
        $this->groups->delete($id);

        return $this->noContent();
    }
}
