<?php

declare(strict_types=1);

namespace App\User\Presentation\Http;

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
use App\User\Application\RegisterUser;
use App\User\Application\UserAuthentication;
use App\User\Domain\Exception\EmailAlreadyRegistered;
use App\User\Domain\Exception\UserBlocked;
use App\User\Infrastructure\Security\AuthenticatedUser;
use App\User\Presentation\Http\Request\ChangePasswordRequest;
use App\User\Presentation\Http\Request\LoginRequest;
use App\User\Presentation\Http\Request\RegisterRequest;
use App\User\Presentation\Http\Response\SessionView;
use App\User\Presentation\Http\Response\UserView;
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

#[Route('/api/v1/auth', format: 'json')]
#[OA\Tag(name: 'Auth')]
final class AuthController extends ApiController
{
    private const string SIGN_IN_LIMITS = 'Sign-in limits, shared by POST /api/v1/auth/login and POST /api/v1/auth/session. '
        .'Per client IP: 5 requests per minute. '
        .'Per account: the key is the entered email, trimmed and lowercased, from any IP. Only 401 invalid_credentials counts as a failure '
        .'(wrong password or unknown email); 422, 403 and 429 do not. Within a sliding 15 minutes, from the 10th failure the next attempt '
        .'is allowed 30 s after the last failure, the delay doubles with each further failure up to 900 s (30, 60, 120, 240, 480, 900); '
        .'there is no permanent lock. During the delay every attempt for that email gets 429 and the password is not checked, even a correct one; '
        .'such a 429 does not extend the delay. A successful sign-in and a password reset by link reset the account counter. '
        .'An unknown email is counted and delayed the same way. The password is not checked for simplicity on sign-in: existing passwords keep working. '
        .'When both limits apply, one 429 is returned. Retry-After is 1–60 for the IP limit and 1–900 for the account delay.';

    private const string NEW_PASSWORD_RULES = 'A new password has 8–4096 characters and must not be easily guessed '
        .'(repeats, sequences such as 12345678 or abcdefgh, common passwords; case, spaces and full-width characters do not help): '
        .'422 validation_failed with a violation of that field which has code password_too_simple. '
        .'A blank or too short password gets only its own error, without a code.';

    public function __construct(
        private readonly RegisterUser $registerUser,
        private readonly UserAuthentication $authentication,
        #[Autowire(service: 'app.security.user_session_cookie')]
        private readonly SessionCookie $sessionCookie,
    ) {
    }

    #[Route('/register', methods: ['POST'])]
    #[DataResponse(UserView::class, 201, 'Registered; sign in to get a token. 409 email_already_registered. '.self::NEW_PASSWORD_RULES)]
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
    #[DataResponse(AccessTokenView::class, description: 'Token for the Authorization header. 401 invalid_credentials, 403 account_blocked, 422 validation_failed, '
        .'429 too_many_requests. Shares all attempt counters (per IP and per account) with POST /api/v1/auth/session.')]
    #[OA\Response(response: 429, ref: '#/components/responses/TooManySignInAttempts')]
    #[OA\Post(description: self::SIGN_IN_LIMITS)]
    #[RateLimit('user_login', key: new Expression('this.signInRateLimitKey(request)'))]
    public function login(#[MapRequestPayload] LoginRequest $request): JsonResponse
    {
        return $this->data(AccessTokenView::fromIssued($this->issueToken($request)));
    }

    #[Route('/session', methods: ['POST'])]
    #[OA\Response(
        response: 204,
        description: 'Browser sign-in: the token is set in the HttpOnly cookie site_session and is not returned in the body. '
            .'Requires the X-CSRF-Protection: 1 header (403 csrf_check_failed); an existing cookie is not read. '
            .'401 invalid_credentials, 403 account_blocked, 422 validation_failed, 429 too_many_requests (all attempt counters shared with POST /api/v1/auth/login).',
    )]
    #[OA\Response(response: 429, ref: '#/components/responses/TooManySignInAttempts')]
    #[OA\Post(description: self::SIGN_IN_LIMITS)]
    #[RequireCsrfProtection]
    #[RateLimit('user_login', key: new Expression('this.signInRateLimitKey(request)'))]
    public function signIn(#[MapRequestPayload] LoginRequest $request): Response
    {
        $token = $this->issueToken($request);

        $response = $this->noContent();
        $this->sessionCookie->issueOn($response, $token);

        return $response;
    }

    #[Route('/session', methods: ['GET'])]
    #[DataResponse(SessionView::class, description: 'The signed-in site user, or user: null for a guest and for an expired, revoked or malformed cookie.')]
    #[Security(name: 'UserToken')]
    #[Security(name: 'UserSession')]
    public function session(#[CurrentUser] ?AuthenticatedUser $identity = null): JsonResponse
    {
        if (null === $identity) {
            return $this->data(new SessionView(null));
        }

        return $this->data(new SessionView(UserView::fromUser($this->authentication->getUser($identity->userId))));
    }

    #[Route('/session', methods: ['DELETE'])]
    #[OA\Response(
        response: 204,
        description: 'Browser sign-out: the token of the current session is revoked and the cookie is removed. '
            .'Also 204 without a usable cookie. Requires the X-CSRF-Protection: 1 header (403 csrf_check_failed, the session stays).',
    )]
    #[Security(name: 'UserSession')]
    #[RequireCsrfProtection]
    public function signOut(#[CurrentUser] ?AuthenticatedUser $identity = null): Response
    {
        if (null !== $identity) {
            $this->authentication->logout($identity->accessTokenId);
        }

        $response = $this->noContent();
        $this->sessionCookie->clearOn($response);

        return $response;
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
    #[Security(name: 'UserSession')]
    #[IsGranted(AuthenticatedUser::ROLE)]
    public function me(#[CurrentUser] AuthenticatedUser $identity): JsonResponse
    {
        return $this->data(UserView::fromUser($this->authentication->getUser($identity->userId)));
    }

    #[Route('/password', methods: ['POST'])]
    #[OA\Response(
        response: 204,
        description: 'Password changed; other sessions are revoked. 422 invalid_current_password. '
            .'new_password is validated before current_password is checked. '.self::NEW_PASSWORD_RULES,
    )]
    #[Security(name: 'UserToken')]
    #[Security(name: 'UserSession')]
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

    /**
     * Rate limiter key of both sign-in endpoints, so a second endpoint does not double the attempts.
     */
    public function signInRateLimitKey(Request $request): string
    {
        return ClientRateLimitKey::of($request, 'user-sign-in');
    }

    private function issueToken(LoginRequest $request): IssuedAccessToken
    {
        try {
            return $this->authentication->login($request->email, $request->password);
        } catch (InvalidCredentials $exception) {
            throw new ApiProblemException(Response::HTTP_UNAUTHORIZED, 'invalid_credentials', $exception->getMessage(), $exception);
        } catch (UserBlocked $exception) {
            throw new ApiProblemException(Response::HTTP_FORBIDDEN, 'account_blocked', $exception->getMessage(), $exception);
        } catch (SignInThrottled $exception) {
            // The same response as the per-IP limit: it must not tell whether the account exists.
            throw new TooManyRequestsHttpException($exception->retryAfterSeconds, previous: $exception);
        }
    }
}
