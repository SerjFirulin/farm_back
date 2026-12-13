<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http;

use App\Admin\Application\AdminManagement;
use App\Admin\Domain\Exception\AdminEmailAlreadyTaken;
use App\Admin\Domain\Model\AdminRole;
use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Admin\Presentation\Http\Request\AdminRequest;
use App\Admin\Presentation\Http\Request\AdminUpdateRequest;
use App\Admin\Presentation\Http\Response\AdminView;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\ApiProblemException;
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
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/admins', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_ADMINISTRATOR)]
#[OA\Tag(name: 'Admin: Administrators')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class AdminManagementController extends ApiController
{
    public function __construct(
        private readonly AdminManagement $admins,
    ) {
    }

    #[ListResponse(AdminView::class)]
    #[Route('', methods: ['GET'])]
    public function list(#[MapQueryString] PaginationQuery $pagination = new PaginationQuery()): JsonResponse
    {
        return $this->paginated($this->admins->list($pagination->toPageRequest()), AdminView::fromAdmin(...));
    }

    #[DataResponse(AdminView::class, 201, 'Created. 409 admin_email_taken. 422 validation_failed, e.g. password shorter than 12 characters (field password).')]
    #[Route('', methods: ['POST'])]
    public function create(#[MapRequestPayload] AdminRequest $request): JsonResponse
    {
        try {
            $admin = $this->admins->create($request->email, $request->password, AdminRole::from($request->role));
        } catch (AdminEmailAlreadyTaken $exception) {
            throw new ApiProblemException(Response::HTTP_CONFLICT, 'admin_email_taken', $exception->getMessage(), $exception);
        }

        return $this->data(AdminView::fromAdmin($admin), Response::HTTP_CREATED);
    }

    #[DataResponse(AdminView::class)]
    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->data(AdminView::fromAdmin($this->admins->get($id)));
    }

    #[DataResponse(AdminView::class, description: 'A new password signs the admin out everywhere and revokes all trusted devices '
        .'(admin_trusted_device cookies) of the account; a role change alone does neither. 409 last_administrator. '
        .'422 validation_failed, e.g. password shorter than 12 characters (field password); nothing is changed then.')]
    #[Route('/{id<\d+>}', methods: ['PUT'])]
    public function update(int $id, #[MapRequestPayload] AdminUpdateRequest $request): JsonResponse
    {
        return $this->data(AdminView::fromAdmin($this->admins->update($id, $request->role(), $request->password)));
    }

    #[OA\Response(response: 204, description: 'Deleted. 409 cannot_delete_self, last_administrator.')]
    #[Route('/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id, #[CurrentUser] AuthenticatedAdmin $identity): Response
    {
        $this->admins->delete($id, $identity->adminId);

        return $this->noContent();
    }
}
