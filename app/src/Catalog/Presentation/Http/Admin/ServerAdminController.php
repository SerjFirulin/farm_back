<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Catalog\Application\Admin\ServerAdministration;
use App\Catalog\Domain\Model\Server;
use App\Catalog\Presentation\Http\Request\GameReference;
use App\Catalog\Presentation\Http\Request\ServerListQuery;
use App\Catalog\Presentation\Http\Request\ServerRequest;
use App\Catalog\Presentation\Http\Response\ServerView;
use App\Media\Application\MediaLibrary;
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

#[Route('/api/v1/admin/servers', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
#[OA\Tag(name: 'Admin: Servers')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class ServerAdminController extends ApiController
{
    public function __construct(
        private readonly ServerAdministration $servers,
        private readonly MediaLibrary $media,
    ) {
    }

    private function view(Server $server): ServerView
    {
        return ServerView::fromServer($server, $this->media);
    }

    #[ListResponse(ServerView::class)]
    #[Route('', methods: ['GET'])]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] ServerListQuery $query = new ServerListQuery(),
    ): JsonResponse {
        return $this->paginated(
            $this->servers->list($pagination->toPageRequest(), $query->gameId, $query->search),
            $this->view(...),
        );
    }

    #[CombinedRequestBody(GameReference::class, ServerRequest::class)]
    #[DataResponse(ServerView::class, 201, 'Created. 422 invalid_attributes with violations per attribute.')]
    #[Route('', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] GameReference $game,
        #[MapRequestPayload] ServerRequest $request,
    ): JsonResponse {
        return $this->data($this->view($this->servers->create($game->gameId, $request->toData())), Response::HTTP_CREATED);
    }

    #[DataResponse(ServerView::class)]
    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->data($this->view($this->servers->get($id)));
    }

    /**
     * Also deactivates the server: {"is_active": false}. Servers have no delete endpoint.
     */
    #[DataResponse(ServerView::class)]
    #[Route('/{id<\d+>}', methods: ['PUT'])]
    public function update(int $id, #[MapRequestPayload] ServerRequest $request): JsonResponse
    {
        return $this->data($this->view($this->servers->update($id, $request->toData())));
    }
}
