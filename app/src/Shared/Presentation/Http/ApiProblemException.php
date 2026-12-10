<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class ApiProblemException extends HttpException
{
    public function __construct(
        int $statusCode,
        public readonly string $errorCode,
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($statusCode, $message, $previous);
    }
}
