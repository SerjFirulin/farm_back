<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http;

use App\Admin\Application\AdminAuthentication;
use App\Admin\Application\AdminSignInSource;
use App\Admin\Domain\Model\AdminSignInEndpoint;
use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Admin\Presentation\Http\Request\AdminLoginRequest;
use App\Admin\Presentation\Http\Response\AdminView;
use App\Shared\Application\Security\InvalidCredentials;
use App\Shared\Application\Security\IssuedAccessToken;
use App\Shared\Application\Security\SignInThrottled;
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
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/auth', format: 'json')]
#[OA\Tag(name: 'Admin: Auth')]
final class AdminAuthController extends ApiController
{
    private const string SIGN_IN_LIMITS = 'Sign-in limits, shared by POST /api/v1/admin/auth/login and POST /api/v1/admin/auth/session. '
        .'Per client IP: 5 requests per minute (sliding window, IPv6 per /64). '
        .'Per account: the key is the entered email, trimmed and lowercased, from any IP. Only 401 invalid_credentials counts as a failure '
        .'(wrong password or unknown email); 422, 403 and 429 do not. Within a sliding 15 minutes, from the 10th failure the next attempt '
        .'is allowed 30 s after the last failure, the delay doubles with each further failure up to 900 s (30, 60, 120, 240, 480, 900); '
        .'there is no permanent lock. During the delay every attempt for that email gets 429 and the password is not checked, even a correct one; '
        .'such a 429 does not extend the delay. A successful sign-in resets the account counter. An unknown email is counted and delayed '
        .'the same way, so codes, bodies and Retry-After do not reveal whether the account exists. '
        .'When both limits apply, one 429 is returned. Retry-After is 1–60 for the IP limit and 1–900 for the account delay.';

    public function __construct(
        private readonly AdminAuthentication $authentication,
        #[Autowire(service: 'app.security.admin_session_cookie')]
        private readonly SessionCookie $sessionCookie,
    ) {
    }

    #[DataResponse(AccessTokenView::class, description: '401 invalid_credentials, 422 validation_failed, 429 too_many_requests. '
        .'Shares both attempt counters (per IP and per account) with POST /api/v1/admin/auth/session.')]
    #[OA\Response(response: 429, ref: '#/components/responses/TooManySignInAttempts')]
    #[OA\Post(description: self::SIGN_IN_LIMITS)]
    #[Route('/login', methods: ['POST'])]
    #[RateLimit('admin_login', key: new Expression('this.signInRateLimitKey(request)'))]
    public function login(#[MapRequestPayload] AdminLoginRequest $request, Request $httpRequest): JsonResponse
    {
        return $this->data(AccessTokenView::fromIssued($this->issueToken($request, $httpRequest, AdminSignInEndpoint::Login)));
    }

    #[OA\Response(
        response: 204,
        description: 'Browser sign-in: the token is set in the HttpOnly cookie admin_session (path /api/v1/admin) and is not returned in the body. '
            .'Requires the X-CSRF-Protection: 1 header (403 csrf_check_failed); an existing cookie is not read. '
            .'401 invalid_credentials, 422 validation_failed, 429 too_many_requests, no cookie is set '
            .'(both attempt counters, per IP and per account, shared with POST /api/v1/admin/auth/login).',
    )]
    #[OA\Response(response: 429, ref: '#/components/responses/TooManySignInAttempts')]
    #[OA\Post(description: self::SIGN_IN_LIMITS)]
    #[Route('/session', methods: ['POST'])]
    #[RequireCsrfProtection]
    #[RateLimit('admin_login', key: new Expression('this.signInRateLimitKey(request)'))]
    public function signIn(#[MapRequestPayload] AdminLoginRequest $request, Request $httpRequest): Response
    {
        $token = $this->issueToken($request, $httpRequest, AdminSignInEndpoint::Session);

        $response = $this->noContent();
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

        $response = $this->noContent();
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

    private function issueToken(AdminLoginRequest $request, Request $httpRequest, AdminSignInEndpoint $endpoint): IssuedAccessToken
    {
        $source = new AdminSignInSource($httpRequest->getClientIp() ?? 'unknown', $endpoint);

        try {
            return $this->authentication->login($request->email, $request->password, $source);
        } catch (InvalidCredentials $exception) {
            throw new ApiProblemException(Response::HTTP_UNAUTHORIZED, 'invalid_credentials', $exception->getMessage(), $exception);
        } catch (SignInThrottled $exception) {
            // The same response as the per-IP limit: it must not tell whether the account exists.
            throw new TooManyRequestsHttpException($exception->retryAfterSeconds, previous: $exception);
        }
    }
}
