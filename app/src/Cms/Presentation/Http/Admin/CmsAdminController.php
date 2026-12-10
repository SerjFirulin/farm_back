<?php

declare(strict_types=1);

namespace App\Cms\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Cms\Application\Admin\CmsAdministration;
use App\Cms\Domain\Model\ContentBlock;
use App\Cms\Presentation\Http\Request\ContentBlockRequest;
use App\Cms\Presentation\Http\Request\PageListQuery;
use App\Cms\Presentation\Http\Request\PageRequest;
use App\Cms\Presentation\Http\Response\ContentBlockView;
use App\Cms\Presentation\Http\Response\PageView;
use App\Media\Application\MediaUrls;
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

#[Route('/api/v1/admin', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
#[OA\Tag(name: 'Admin: CMS')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class CmsAdminController extends ApiController
{
    public function __construct(
        private readonly CmsAdministration $cms,
        private readonly MediaUrls $media,
    ) {
    }

    #[ListResponse(PageView::class)]
    #[Route('/pages', methods: ['GET'])]
    public function pages(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] PageListQuery $query = new PageListQuery(),
    ): JsonResponse {
        return $this->paginated($this->cms->pages($pagination->toPageRequest(), $query->status()), PageView::fromPage(...));
    }

    #[DataResponse(PageView::class, 201, 'Created. 409 page_slug_taken.')]
    #[Route('/pages', methods: ['POST'])]
    public function createPage(#[MapRequestPayload] PageRequest $request): JsonResponse
    {
        return $this->data(PageView::fromPage($this->cms->createPage($request->toData())), Response::HTTP_CREATED);
    }

    #[DataResponse(PageView::class)]
    #[Route('/pages/{id<\d+>}', methods: ['GET'])]
    public function page(int $id): JsonResponse
    {
        return $this->data(PageView::fromPage($this->cms->page($id)));
    }

    #[DataResponse(PageView::class)]
    #[Route('/pages/{id<\d+>}', methods: ['PUT'])]
    public function updatePage(int $id, #[MapRequestPayload] PageRequest $request): JsonResponse
    {
        return $this->data(PageView::fromPage($this->cms->updatePage($id, $request->toData())));
    }

    #[OA\Response(response: 204, description: 'Deleted.')]
    #[Route('/pages/{id<\d+>}', methods: ['DELETE'])]
    public function deletePage(int $id): Response
    {
        $this->cms->deletePage($id);

        return $this->noContent();
    }

    #[ListResponse(ContentBlockView::class)]
    #[Route('/content-blocks', methods: ['GET'])]
    public function blocks(#[MapQueryString] PaginationQuery $pagination = new PaginationQuery()): JsonResponse
    {
        return $this->paginated($this->cms->blocks($pagination->toPageRequest()), $this->blockView(...));
    }

    #[DataResponse(ContentBlockView::class, 201, 'Created. 409 block_code_taken.')]
    #[Route('/content-blocks', methods: ['POST'])]
    public function createBlock(#[MapRequestPayload] ContentBlockRequest $request): JsonResponse
    {
        return $this->data($this->blockView($this->cms->createBlock($request->toData())), Response::HTTP_CREATED);
    }

    #[DataResponse(ContentBlockView::class)]
    #[Route('/content-blocks/{id<\d+>}', methods: ['GET'])]
    public function block(int $id): JsonResponse
    {
        return $this->data($this->blockView($this->cms->block($id)));
    }

    #[DataResponse(ContentBlockView::class)]
    #[Route('/content-blocks/{id<\d+>}', methods: ['PUT'])]
    public function updateBlock(int $id, #[MapRequestPayload] ContentBlockRequest $request): JsonResponse
    {
        return $this->data($this->blockView($this->cms->updateBlock($id, $request->toData())));
    }

    #[OA\Response(response: 204, description: 'Deleted.')]
    #[Route('/content-blocks/{id<\d+>}', methods: ['DELETE'])]
    public function deleteBlock(int $id): Response
    {
        $this->cms->deleteBlock($id);

        return $this->noContent();
    }

    private function blockView(ContentBlock $block): ContentBlockView
    {
        return ContentBlockView::fromBlock($block, $this->media);
    }
}
