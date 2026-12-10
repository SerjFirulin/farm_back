<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Catalog\Application\Admin\AttributeTemplateAdministration;
use App\Catalog\Presentation\Http\Request\AttributeTemplateRequest;
use App\Catalog\Presentation\Http\Request\GameFilterQuery;
use App\Catalog\Presentation\Http\Request\GameReference;
use App\Catalog\Presentation\Http\Response\AttributeTemplateView;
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

#[Route('/api/v1/admin/attribute-templates', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
#[OA\Tag(name: 'Admin: Attribute templates')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class AttributeTemplateAdminController extends ApiController
{
    public function __construct(
        private readonly AttributeTemplateAdministration $templates,
    ) {
    }

    #[ListResponse(AttributeTemplateView::class)]
    #[Route('', methods: ['GET'])]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] GameFilterQuery $query = new GameFilterQuery(),
    ): JsonResponse {
        return $this->paginated(
            $this->templates->list($pagination->toPageRequest(), $query->gameId),
            AttributeTemplateView::fromTemplate(...),
        );
    }

    #[CombinedRequestBody(GameReference::class, AttributeTemplateRequest::class)]
    #[DataResponse(AttributeTemplateView::class, 201)]
    #[Route('', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] GameReference $game,
        #[MapRequestPayload] AttributeTemplateRequest $request,
    ): JsonResponse {
        return $this->data(
            AttributeTemplateView::fromTemplate($this->templates->create($game->gameId, $request->toData())),
            Response::HTTP_CREATED,
        );
    }

    #[DataResponse(AttributeTemplateView::class)]
    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->data(AttributeTemplateView::fromTemplate($this->templates->get($id)));
    }

    #[DataResponse(AttributeTemplateView::class, description: 'Changes are visible in the catalog at once.')]
    #[Route('/{id<\d+>}', methods: ['PUT'])]
    public function update(int $id, #[MapRequestPayload] AttributeTemplateRequest $request): JsonResponse
    {
        return $this->data(AttributeTemplateView::fromTemplate($this->templates->update($id, $request->toData())));
    }

    #[OA\Response(response: 204, description: 'Deleted. 409 template_in_use.')]
    #[Route('/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id): Response
    {
        $this->templates->delete($id);

        return $this->noContent();
    }
}
