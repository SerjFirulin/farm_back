<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Application\Ai\AiState;
use OpenApi\Attributes as OA;

/**
 * The AI service of the sections "news" and "leagues" (T-166, contract, 3.1). The key is never returned, only whether it is set.
 */
final readonly class AiStateView
{
    public function __construct(
        #[OA\Property(example: 'anthropic')]
        public string $provider,
        #[OA\Property(example: 'claude-haiku-5-5')]
        public string $model,
        public bool $keyConfigured,
        #[OA\Property(description: '"custom" — the address of the service is replaced (stand)', enum: ['default', 'custom'])]
        public string $endpoint,
        public bool $configValid,
        public int $callsPerRun,
        public int $callsPerDay,
        public int $maxOutputTokens,
        #[OA\Property(description: 'Requests to the service since 00:00 Moscow time, both sections; dry runs send none')]
        public int $callsToday,
    ) {
    }

    public static function fromState(AiState $state): self
    {
        return new self(
            $state->provider,
            $state->model,
            $state->keyConfigured,
            $state->defaultEndpoint ? 'default' : 'custom',
            $state->configValid,
            $state->callsPerRun,
            $state->callsPerDay,
            $state->maxOutputTokens,
            $state->callsToday,
        );
    }
}
