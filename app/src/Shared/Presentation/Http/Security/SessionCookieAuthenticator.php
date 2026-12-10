<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Security;

use App\Shared\Presentation\Http\ApiErrorResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\AccessToken\HeaderAccessTokenExtractor;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Browser sign-in by the HttpOnly session cookie, next to the Bearer access_token authenticator.
 *
 * - A Bearer token in the Authorization header wins: the cookie is not read at all.
 *   Any other Authorization value (Basic, empty Bearer) does not switch the cookie off.
 * - The sign-in action never reads the old cookie, so a new sign-in is not attributed to the previous account.
 * - An unusable cookie (expired, revoked, malformed, blocked account) or a data-changing request
 *   without the CSRF proof leaves the request anonymous: public actions work, protected ones answer 401 or 403.
 * - Infrastructure errors are not authentication failures and still end in 5xx.
 */
final class SessionCookieAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    private readonly HeaderAccessTokenExtractor $bearerExtractor;

    public function __construct(
        private readonly SessionCookie $cookie,
        private readonly AccessTokenHandlerInterface $tokenHandler,
        private readonly CsrfProtection $csrfProtection,
        private readonly ApiAuthenticationErrorHandler $errorHandler,
        private readonly string $signInPath,
    ) {
        $this->bearerExtractor = new HeaderAccessTokenExtractor();
    }

    public function supports(Request $request): bool
    {
        if (null !== $this->bearerExtractor->extractAccessToken($request)) {
            return false;
        }

        if ($request->isMethod(Request::METHOD_POST) && $this->signInPath === $request->getPathInfo()) {
            return false;
        }

        return null !== $this->cookie->valueFrom($request);
    }

    public function authenticate(Request $request): Passport
    {
        if (!$this->csrfProtection->allows($request)) {
            throw new BadCredentialsException('The session cookie is not used without the CSRF proof.');
        }

        $token = $this->cookie->valueFrom($request)
            ?? throw new BadCredentialsException('No session cookie.');

        return new SelfValidatingPassport($this->tokenHandler->getUserBadgeFrom($token));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return null;
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        if (null !== $this->cookie->valueFrom($request) && !$this->csrfProtection->allows($request)) {
            return ApiErrorResponse::create(Response::HTTP_FORBIDDEN, CsrfProtection::ERROR_CODE, CsrfProtection::ERROR_MESSAGE);
        }

        return $this->errorHandler->start($request, $authException);
    }
}
