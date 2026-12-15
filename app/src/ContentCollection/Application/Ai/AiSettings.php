<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

/**
 * Settings of the sections that use the AI service, from the environment of the server (T-166, contract, 6.1).
 * Wrong values are reported by the names of the variables only: a value may be a mistyped key.
 * The key itself leaves this object only for the request header (see AiTextClient).
 */
final readonly class AiSettings
{
    public const string PROVIDER = 'anthropic';
    public const string DEFAULT_MODEL = 'claude-haiku-5-5';
    public const string DEFAULT_BASE_URL = 'https://api.anthropic.com';
    public const int DEFAULT_MAX_OUTPUT_TOKENS = 4000;
    public const int DEFAULT_CALLS_PER_RUN = 8;
    public const int DEFAULT_CALLS_PER_DAY = 30;
    public const int DEFAULT_NEWS_PER_RUN = 5;
    public const int DEFAULT_NEWS_PER_GAME_DAY = 3;

    private const string MASK = '***';

    /**
     * @param string|null  $apiKey         null — no key is set
     * @param string|null  $sourcesStubUrl base address of the feed stub of the stand; null — the real feeds
     * @param list<string> $errors         wrong variables with their rules, without values
     */
    public function __construct(
        #[\SensitiveParameter]
        private ?string $apiKey,
        public string $model,
        public string $baseUrl,
        public int $maxOutputTokens,
        public int $callsPerRun,
        public int $callsPerDay,
        public int $newsPerRun,
        public int $newsPerGameDay,
        public ?string $sourcesStubUrl,
        public array $errors,
    ) {
    }

    public function hasKey(): bool
    {
        return null !== $this->apiKey;
    }

    public function isValid(): bool
    {
        return [] === $this->errors;
    }

    public function isDefaultEndpoint(): bool
    {
        return self::DEFAULT_BASE_URL === $this->baseUrl;
    }

    /**
     * The key for the authentication header of the request; nowhere else.
     */
    public function apiKey(): string
    {
        return $this->apiKey ?? throw new \LogicException('No key of the AI service is set.');
    }

    /**
     * The text with every occurrence of the key replaced by "***", for messages that may echo the request.
     */
    public function withoutKey(string $text): string
    {
        return null === $this->apiKey ? $text : str_replace($this->apiKey, self::MASK, $text);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'apiKey' => null === $this->apiKey ? null : self::MASK,
            'model' => $this->model,
            'baseUrl' => $this->baseUrl,
            'maxOutputTokens' => $this->maxOutputTokens,
            'callsPerRun' => $this->callsPerRun,
            'callsPerDay' => $this->callsPerDay,
            'newsPerRun' => $this->newsPerRun,
            'newsPerGameDay' => $this->newsPerGameDay,
            'sourcesStubUrl' => $this->sourcesStubUrl,
            'errors' => $this->errors,
        ];
    }
}
