<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http;

use App\Admin\Application\AdminAuthentication;
use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Admin\Presentation\Http\Request\AdminLoginRequest;
use App\Admin\Presentation\Http\Response\AdminView;
use App\Shared\Application\Security\InvalidCredentials;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\ApiProblemException;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\Response\AccessTokenView;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/auth', format: 'json')]
#[OA\Tag(name: 'Admin: Auth')]
final class AdminAuthController extends ApiController
{
    public function __construct(
        private readonly AdminAuthentication $authentication,
    ) {
    }

    #[DataResponse(AccessTokenView::class, description: '401 invalid_credentials.')]
    #[Route('/login', methods: ['POST'])]
    #[RateLimit('admin_login')]
    public function login(#[MapRequestPayload] AdminLoginRequest $request): JsonResponse
    {
        try {
            $token = $this->authentication->login($request->email, $request->password);
        } catch (InvalidCredentials $exception) {
            throw new ApiProblemException(Response::HTTP_UNAUTHORIZED, 'invalid_credentials', $exception->getMessage(), $exception);
        }

        return $this->data(AccessTokenView::fromIssued($token));
    }

    #[OA\Response(response: 204, description: 'The current token is revoked.')]
    #[Security(name: 'AdminToken')]
    #[Route('/logout', methods: ['POST'])]
    #[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
    public function logout(#[CurrentUser] AuthenticatedAdmin $identity): Response
    {
        $this->authentication->logout($identity->accessTokenId);

        return $this->noContent();
    }

    #[DataResponse(AdminView::class)]
    #[Security(name: 'AdminToken')]
    #[Route('/me', methods: ['GET'])]
    #[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
    public function me(#[CurrentUser] AuthenticatedAdmin $identity): JsonResponse
    {
        return $this->data(AdminView::fromAdmin($this->authentication->getAdmin($identity->adminId)));
    }
}
