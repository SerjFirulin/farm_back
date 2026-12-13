<?php

declare(strict_types=1);

namespace App\User\Presentation\Http;

use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\ApiProblemException;
use App\Shared\Presentation\Http\ClientRateLimitKey;
use App\Shared\Presentation\Http\RequestLocale;
use App\Shared\Presentation\Http\Security\SessionCookie;
use App\User\Application\PasswordReset;
use App\User\Domain\Exception\InvalidPasswordResetToken;
use App\User\Domain\Model\User;
use App\User\Presentation\Http\Request\PasswordResetConfirmRequest;
use App\User\Presentation\Http\Request\PasswordResetRequest;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Password reset of a site user (T-084). Neither endpoint reads the session cookie.
 */
#[Route('/api/v1/auth/password-reset', format: 'json')]
#[OA\Tag(name: 'Auth')]
final class PasswordResetController extends ApiController
{
    public function __construct(
        private readonly PasswordReset $passwordReset,
        private readonly RequestLocale $locale,
        private readonly RateLimiterFactoryInterface $passwordResetRequestEmailLimiter,
        #[Autowire(service: 'app.security.user_session_cookie')]
        private readonly SessionCookie $sessionCookie,
    ) {
    }

    #[Route('', methods: ['POST'])]
    #[OA\Response(
        response: 202,
        description: 'Accepted. The same code, body and headers whether the email belongs to an active site user, a blocked one, an administrator or nobody: '
            .'only an active site user gets a reset email (queued, in the Accept-Language language) with the link {site_url}/{locale}/reset-password#token=<token>, '
            .'valid for 60 minutes; earlier links of the user stop working. Cache-Control: no-store. '
            .'422 validation_failed (field email), 429 too_many_requests with Retry-After (10 per hour per IP, 3 per hour per normalized email).',
        content: new OA\JsonContent(properties: [new OA\Property(property: 'data', properties: [new OA\Property(property: 'accepted', type: 'boolean', example: true)], type: 'object')]),
    )]
    #[RateLimit('password_reset_request_ip', key: new Expression('this.requestRateLimitKey(request)'))]
    public function request(#[MapRequestPayload] PasswordResetRequest $request): JsonResponse
    {
        $limit = $this->passwordResetRequestEmailLimiter->create(User::normalizeEmail($request->email))->consume();

        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(0, $limit->getRetryAfter()->getTimestamp() - time()));
        }

        $this->passwordReset->requestLink($request->email, $this->locale->current());

        return $this->data(['accepted' => true], Response::HTTP_ACCEPTED);
    }

    #[Route('/confirm', methods: ['POST'])]
    #[OA\Response(
        response: 200,
        description: 'Password changed. All reset links and all sessions of the user (cookie and Bearer) are revoked, the site_session cookie is removed; no sign-in. '
            .'The failed sign-in counter of the account is reset. '
            .'Cache-Control: no-store. 422 validation_failed (field password: the same rules and errors as password in POST /api/v1/auth/register, '
            .'including code password_too_simple; the token stays valid), '
            .'422 invalid_reset_token (unknown, expired, used or replaced token, blocked or deleted user; the reason is not disclosed), '
            .'429 too_many_requests with Retry-After (10 per minute per IP).',
        content: new OA\JsonContent(properties: [new OA\Property(property: 'data', properties: [new OA\Property(property: 'password_changed', type: 'boolean', example: true)], type: 'object')]),
    )]
    #[RateLimit('password_reset_confirm', key: new Expression('this.confirmRateLimitKey(request)'))]
    public function confirm(#[MapRequestPayload] PasswordResetConfirmRequest $request): JsonResponse
    {
        try {
            $this->passwordReset->resetPassword($request->token, $request->password);
        } catch (InvalidPasswordResetToken $exception) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'invalid_reset_token', $exception->getMessage(), $exception);
        }

        $response = $this->data(['password_changed' => true]);
        $this->sessionCookie->clearOn($response);

        return $response;
    }

    public function requestRateLimitKey(Request $request): string
    {
        return ClientRateLimitKey::of($request, 'password-reset-request');
    }

    public function confirmRateLimitKey(Request $request): string
    {
        return ClientRateLimitKey::of($request, 'password-reset-confirm');
    }
}
