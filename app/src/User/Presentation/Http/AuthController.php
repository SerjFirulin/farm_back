<?php

declare(strict_types=1);

namespace App\User\Presentation\Http;

use App\Shared\Application\Security\InvalidCredentials;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\ApiProblemException;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\Response\AccessTokenView;
use App\User\Application\RegisterUser;
use App\User\Application\UserAuthentication;
use App\User\Domain\Exception\EmailAlreadyRegistered;
use App\User\Domain\Exception\UserBlocked;
use App\User\Infrastructure\Security\AuthenticatedUser;
use App\User\Presentation\Http\Request\ChangePasswordRequest;
use App\User\Presentation\Http\Request\LoginRequest;
use App\User\Presentation\Http\Request\RegisterRequest;
use App\User\Presentation\Http\Response\UserView;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/auth', format: 'json')]
#[OA\Tag(name: 'Auth')]
final class AuthController extends ApiController
{
    public function __construct(
        private readonly RegisterUser $registerUser,
        private readonly UserAuthentication $authentication,
    ) {
    }

    #[Route('/register', methods: ['POST'])]
    #[DataResponse(UserView::class, 201, 'Registered; sign in to get a token. 409 email_already_registered.')]
    #[RateLimit('user_registration')]
    public function register(#[MapRequestPayload] RegisterRequest $request): JsonResponse
    {
        try {
            $user = $this->registerUser->register($request->email, $request->password);
        } catch (EmailAlreadyRegistered $exception) {
            throw new ApiProblemException(Response::HTTP_CONFLICT, 'email_already_registered', $exception->getMessage(), $exception);
        }

        return $this->data(UserView::fromUser($user), Response::HTTP_CREATED);
    }

    #[Route('/login', methods: ['POST'])]
    #[DataResponse(AccessTokenView::class, description: 'Token for the Authorization header. 401 invalid_credentials, 403 account_blocked.')]
    #[RateLimit('user_login')]
    public function login(#[MapRequestPayload] LoginRequest $request): JsonResponse
    {
        try {
            $token = $this->authentication->login($request->email, $request->password);
        } catch (InvalidCredentials $exception) {
            throw new ApiProblemException(Response::HTTP_UNAUTHORIZED, 'invalid_credentials', $exception->getMessage(), $exception);
        } catch (UserBlocked $exception) {
            throw new ApiProblemException(Response::HTTP_FORBIDDEN, 'account_blocked', $exception->getMessage(), $exception);
        }

        return $this->data(AccessTokenView::fromIssued($token));
    }

    #[Route('/logout', methods: ['POST'])]
    #[OA\Response(response: 204, description: 'The current token is revoked.')]
    #[Security(name: 'UserToken')]
    #[IsGranted(AuthenticatedUser::ROLE)]
    public function logout(#[CurrentUser] AuthenticatedUser $identity): Response
    {
        $this->authentication->logout($identity->accessTokenId);

        return $this->noContent();
    }

    #[Route('/me', methods: ['GET'])]
    #[DataResponse(UserView::class)]
    #[Security(name: 'UserToken')]
    #[IsGranted(AuthenticatedUser::ROLE)]
    public function me(#[CurrentUser] AuthenticatedUser $identity): JsonResponse
    {
        return $this->data(UserView::fromUser($this->authentication->getUser($identity->userId)));
    }

    #[Route('/password', methods: ['POST'])]
    #[OA\Response(response: 204, description: 'Password changed; other sessions are revoked. 422 invalid_current_password.')]
    #[Security(name: 'UserToken')]
    #[IsGranted(AuthenticatedUser::ROLE)]
    #[RateLimit('user_login')]
    public function changePassword(
        #[CurrentUser] AuthenticatedUser $identity,
        #[MapRequestPayload] ChangePasswordRequest $request,
    ): Response {
        try {
            $this->authentication->changePassword(
                $identity->userId,
                $identity->accessTokenId,
                $request->currentPassword,
                $request->newPassword,
            );
        } catch (InvalidCredentials $exception) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'invalid_current_password', 'Current password is invalid.', $exception);
        }

        return $this->noContent();
    }
}
