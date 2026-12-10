<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Catalog\Application\Admin\GameAdministration;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Presentation\Http\Request\GameListQuery;
use App\Catalog\Presentation\Http\Request\GameRequest;
use App\Catalog\Presentation\Http\Response\GameView;
use App\Media\Application\MediaLibrary;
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

#[Route('/api/v1/admin/games', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
#[OA\Tag(name: 'Admin: Games')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class GameAdminController extends ApiController
{
    public function __construct(
        private readonly GameAdministration $games,
        private readonly MediaLibrary $media,
    ) {
    }

    private function view(Game $game): GameView
    {
        return GameView::fromGame($game, $this->media);
    }

    #[ListResponse(GameView::class)]
    #[Route('', methods: ['GET'])]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] GameListQuery $query = new GameListQuery(),
    ): JsonResponse {
        return $this->paginated($this->games->list($pagination->toPageRequest(), $query->search), $this->view(...));
    }

    #[DataResponse(GameView::class, 201, 'Created. 409 game_slug_taken.')]
    #[Route('', methods: ['POST'])]
    public function create(#[MapRequestPayload] GameRequest $request): JsonResponse
    {
        return $this->data($this->view($this->games->create($request->toData())), Response::HTTP_CREATED);
    }

    #[DataResponse(GameView::class)]
    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->data($this->view($this->games->get($id)));
    }

    #[DataResponse(GameView::class, description: '409 game_slug_taken.')]
    #[Route('/{id<\d+>}', methods: ['PUT'])]
    public function update(int $id, #[MapRequestPayload] GameRequest $request): JsonResponse
    {
        return $this->data($this->view($this->games->update($id, $request->toData())));
    }

    #[OA\Response(response: 204, description: 'Deleted. 409 game_in_use while templates, servers or groups reference the game.')]
    #[Route('/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id): Response
    {
        $this->games->delete($id);

        return $this->noContent();
    }
}
