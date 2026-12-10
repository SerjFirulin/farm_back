<?php

declare(strict_types=1);

namespace App\News\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Media\Application\MediaLibrary;
use App\News\Application\Admin\NewsAdministration;
use App\News\Domain\Model\News;
use App\News\Presentation\Http\Request\NewsListQuery;
use App\News\Presentation\Http\Request\NewsRequest;
use App\News\Presentation\Http\Response\NewsView;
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

#[Route('/api/v1/admin/news', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
#[OA\Tag(name: 'Admin: News')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class NewsAdminController extends ApiController
{
    public function __construct(
        private readonly NewsAdministration $news,
        private readonly MediaLibrary $media,
    ) {
    }

    private function view(News $news): NewsView
    {
        return NewsView::fromNews($news, $this->media);
    }

    #[ListResponse(NewsView::class)]
    #[Route('', methods: ['GET'])]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] NewsListQuery $query = new NewsListQuery(),
    ): JsonResponse {
        return $this->paginated($this->news->list($pagination->toPageRequest(), $query->status()), $this->view(...));
    }

    #[DataResponse(NewsView::class, 201)]
    #[Route('', methods: ['POST'])]
    public function create(#[MapRequestPayload] NewsRequest $request): JsonResponse
    {
        return $this->data($this->view($this->news->create($request->toData())), Response::HTTP_CREATED);
    }

    #[DataResponse(NewsView::class)]
    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->data($this->view($this->news->get($id)));
    }

    #[DataResponse(NewsView::class)]
    #[Route('/{id<\d+>}', methods: ['PUT'])]
    public function update(int $id, #[MapRequestPayload] NewsRequest $request): JsonResponse
    {
        return $this->data($this->view($this->news->update($id, $request->toData())));
    }

    #[OA\Response(response: 204, description: 'Deleted together with its likes.')]
    #[Route('/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id): Response
    {
        $this->news->delete($id);

        return $this->noContent();
    }
}
