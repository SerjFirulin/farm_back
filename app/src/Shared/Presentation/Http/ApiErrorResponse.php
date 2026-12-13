<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Error body contract for every API response:
 * {"error": {"code": string, "message": string, "violations"?: [{"field": string, "message": string, "code"?: string}]}}.
 */
final class ApiErrorResponse
{
    /**
     * @param list<array{field: string, message: string, code?: string}> $violations
     * @param array<string, string>                                      $headers
     */
    public static function create(
        int $status,
        string $code,
        string $message,
        array $violations = [],
        array $headers = [],
    ): JsonResponse {
        $error = ['code' => $code, 'message' => $message];

        if ([] !== $violations) {
            $error['violations'] = $violations;
        }

        return new JsonResponse(['error' => $error], $status, $headers);
    }
}
