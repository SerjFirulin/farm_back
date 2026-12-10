<?php

declare(strict_types=1);

namespace App\User\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\OpenApi\ListResponse;
use App\Shared\Presentation\Http\Request\PaginationQuery;
use App\User\Application\UserManagement;
use App\User\Presentation\Http\Request\UserListQuery;
use App\User\Presentation\Http\Response\UserAdminView;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/users', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_ADMINISTRATOR)]
#[OA\Tag(name: 'Admin: Users')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class UserAdminController extends ApiController
{
    public function __construct(
        private readonly UserManagement $users,
    ) {
    }

    #[ListResponse(UserAdminView::class)]
    #[Route('', methods: ['GET'])]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] UserListQuery $query = new UserListQuery(),
    ): JsonResponse {
        return $this->paginated($this->users->list($pagination->toPageRequest(), $query->search), UserAdminView::fromUser(...));
    }

    #[DataResponse(UserAdminView::class)]
    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->data(UserAdminView::fromUser($this->users->get($id)));
    }

    /**
     * Blocked users cannot sign in, their tokens are revoked.
     */
    #[DataResponse(UserAdminView::class)]
    #[Route('/{id<\d+>}/block', methods: ['POST'])]
    public function block(int $id): JsonResponse
    {
        return $this->data(UserAdminView::fromUser($this->users->block($id)));
    }

    #[DataResponse(UserAdminView::class)]
    #[Route('/{id<\d+>}/unblock', methods: ['POST'])]
    public function unblock(int $id): JsonResponse
    {
        return $this->data(UserAdminView::fromUser($this->users->unblock($id)));
    }
}
