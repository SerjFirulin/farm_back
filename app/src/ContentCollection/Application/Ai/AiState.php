<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

/**
 * The AI service as the admin screen sees it, without requests to the service. Never the key or a part of it.
 */
final readonly class AiState
{
    public function __construct(
        public string $provider,
        public string $model,
        public bool $keyConfigured,
        public bool $defaultEndpoint,
        public bool $configValid,
        public int $callsPerRun,
        public int $callsPerDay,
        public int $maxOutputTokens,
        public int $callsToday,
    ) {
    }

    public static function of(AiSettings $settings, int $callsToday): self
    {
        return new self(
            AiSettings::PROVIDER,
            $settings->model,
            $settings->hasKey(),
            $settings->isDefaultEndpoint(),
            $settings->isValid(),
            $settings->callsPerRun,
            $settings->callsPerDay,
            $settings->maxOutputTokens,
            $callsToday,
        );
    }
}
