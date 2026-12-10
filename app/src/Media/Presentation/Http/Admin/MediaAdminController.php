<?php

declare(strict_types=1);

namespace App\Media\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Media\Application\MediaLibrary;
use App\Media\Application\UploadedImage;
use App\Media\Domain\Model\MediaFile;
use App\Media\Presentation\Http\Response\MediaView;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\OpenApi\ListResponse;
use App\Shared\Presentation\Http\Request\PaginationQuery;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Image uploads. Upload first, then reference the returned id as logo_id / image_id of a game, server or news item.
 */
#[Route('/api/v1/admin/media', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
#[OA\Tag(name: 'Admin: Media')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class MediaAdminController extends ApiController
{
    public const string MAX_SIZE = '5M';

    public function __construct(
        private readonly MediaLibrary $media,
    ) {
    }

    #[ListResponse(MediaView::class)]
    #[Route('', methods: ['GET'])]
    public function list(#[MapQueryString] PaginationQuery $pagination = new PaginationQuery()): JsonResponse
    {
        return $this->paginated($this->media->list($pagination->toPageRequest()), $this->view(...));
    }

    /**
     * multipart/form-data with the image in the "file" field.
     */
    #[OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(required: ['file'], properties: [new OA\Property(property: 'file', description: 'JPEG, PNG or WebP up to 5 MB.', type: 'string', format: 'binary')])))]
    #[DataResponse(MediaView::class, 201)]
    #[Route('', methods: ['POST'])]
    public function upload(
        #[MapUploadedFile([
            new Assert\NotNull(),
            new Assert\Image(maxSize: self::MAX_SIZE, mimeTypes: ['image/jpeg', 'image/png', 'image/webp']),
        ])]
        UploadedFile $file,
    ): JsonResponse {
        $mimeType = $file->getMimeType() ?? 'application/octet-stream';

        return $this->data($this->view($this->media->upload(new UploadedImage($file->getPathname(), $mimeType))), Response::HTTP_CREATED);
    }

    #[DataResponse(MediaView::class)]
    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->data($this->view($this->media->get($id)));
    }

    #[OA\Response(response: 204, description: 'Deleted with the file. 409 media_in_use.')]
    #[Route('/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id): Response
    {
        $this->media->delete($id);

        return $this->noContent();
    }

    private function view(MediaFile $file): MediaView
    {
        return MediaView::fromFile($file, $this->media->url($file));
    }
}
