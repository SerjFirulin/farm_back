<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

use App\ContentCollection\Domain\Model\AiCallResult;

/**
 * What one HTTP request to the AI service gave, in terms of the contract (T-166, 5.4) rather than of the provider.
 */
final readonly class AiExchange
{
    /**
     * @param string|null $text       joined text blocks of an answer (Answered, Truncated); untrusted data
     * @param int|null    $retryAfter seconds the service asked to wait before a retry
     * @param string|null $detail     technical explanation in English, without the key and the request headers
     */
    public function __construct(
        public AiCallResult $result,
        public ?string $text = null,
        public ?int $httpStatus = null,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
        public ?int $retryAfter = null,
        public ?string $detail = null,
    ) {
    }
}
