<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http;

use App\Admin\Application\AdminAuthentication;
use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Admin\Presentation\Http\Request\AdminLoginRequest;
use App\Admin\Presentation\Http\Response\AdminView;
use App\Shared\Application\Security\InvalidCredentials;
use App\Shared\Application\Security\IssuedAccessToken;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\ApiProblemException;
use App\Shared\Presentation\Http\ClientRateLimitKey;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\Response\AccessTokenView;
use App\Shared\Presentation\Http\Security\RequireCsrfProtection;
use App\Shared\Presentation\Http\Security\SessionCookie;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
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
        #[Autowire(service: 'app.security.admin_session_cookie')]
        private readonly SessionCookie $sessionCookie,
    ) {
    }

    #[DataResponse(AccessTokenView::class, description: '401 invalid_credentials. Shares the attempt counter with POST /api/v1/admin/auth/session.')]
    #[Route('/login', methods: ['POST'])]
    #[RateLimit('admin_login', key: new Expression('this.signInRateLimitKey(request)'))]
    public function login(#[MapRequestPayload] AdminLoginRequest $request): JsonResponse
    {
        return $this->data(AccessTokenView::fromIssued($this->issueToken($request)));
    }

    #[OA\Response(
        response: 204,
        description: 'Browser sign-in: the token is set in the HttpOnly cookie admin_session (path /api/v1/admin) and is not returned in the body. '
            .'Requires the X-CSRF-Protection: 1 header (403 csrf_check_failed); an existing cookie is not read. '
            .'401 invalid_credentials, 422 validation_failed, 429 too_many_requests (counter shared with POST /api/v1/admin/auth/login).',
    )]
    #[Route('/session', methods: ['POST'])]
    #[RequireCsrfProtection]
    #[RateLimit('admin_login', key: new Expression('this.signInRateLimitKey(request)'))]
    public function signIn(#[MapRequestPayload] AdminLoginRequest $request): Response
    {
        $token = $this->issueToken($request);

        $response = $this->sessionResponse($this->noContent());
        $this->sessionCookie->issueOn($response, $token);

        return $response;
    }

    #[OA\Response(
        response: 204,
        description: 'Browser sign-out: the token of the current session is revoked and the cookie is removed. '
            .'Also 204 without a usable cookie. Requires the X-CSRF-Protection: 1 header (403 csrf_check_failed, the session stays).',
    )]
    #[Security(name: 'AdminSession')]
    #[Route('/session', methods: ['DELETE'])]
    #[RequireCsrfProtection]
    public function signOut(#[CurrentUser] ?AuthenticatedAdmin $identity = null): Response
    {
        if (null !== $identity) {
            $this->authentication->logout($identity->accessTokenId);
        }

        $response = $this->sessionResponse($this->noContent());
        $this->sessionCookie->clearOn($response);

        return $response;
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
    #[Security(name: 'AdminSession')]
    #[Route('/me', methods: ['GET'])]
    #[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
    public function me(#[CurrentUser] AuthenticatedAdmin $identity): JsonResponse
    {
        return $this->data(AdminView::fromAdmin($this->authentication->getAdmin($identity->adminId)));
    }

    /**
     * Rate limiter key of both sign-in endpoints, so a second endpoint does not double the attempts.
     */
    public function signInRateLimitKey(Request $request): string
    {
        return ClientRateLimitKey::of($request, 'admin-sign-in');
    }

    private function issueToken(AdminLoginRequest $request): IssuedAccessToken
    {
        try {
            return $this->authentication->login($request->email, $request->password);
        } catch (InvalidCredentials $exception) {
            throw new ApiProblemException(Response::HTTP_UNAUTHORIZED, 'invalid_credentials', $exception->getMessage(), $exception);
        }
    }

    private function sessionResponse(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
