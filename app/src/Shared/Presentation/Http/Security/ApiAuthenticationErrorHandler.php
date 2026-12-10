<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Security;

use App\Shared\Presentation\Http\ApiErrorResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\DisabledException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * JSON responses for the API firewalls: missing credentials (entry point)
 * and a rejected access token (failure handler).
 */
final class ApiAuthenticationErrorHandler implements AuthenticationEntryPointInterface, AuthenticationFailureHandlerInterface
{
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return ApiErrorResponse::create(
            Response::HTTP_UNAUTHORIZED,
            'unauthorized',
            'Authentication required.',
            headers: ['WWW-Authenticate' => 'Bearer'],
        );
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        if ($exception instanceof DisabledException) {
            return ApiErrorResponse::create(Response::HTTP_FORBIDDEN, 'account_blocked', 'Account is blocked.');
        }

        return ApiErrorResponse::create(
            Response::HTTP_UNAUTHORIZED,
            'invalid_token',
            'Access token is invalid or expired.',
            headers: ['WWW-Authenticate' => 'Bearer error="invalid_token"'],
        );
    }
}
