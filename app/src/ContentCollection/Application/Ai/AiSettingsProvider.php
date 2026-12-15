<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the variables of the contract (T-166, 6.1) when a section runs or the screen is opened, not when the container
 * is built: a wrong value must not stop the containers, it stops only the sections "news" and "leagues".
 * An empty value means the default; an empty key means "no key".
 */
final readonly class AiSettingsProvider
{
    private const string PROD = 'prod';
    private const string ADDRESS_PATTERN = '~^https?://[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:\d{1,5})?/?$~iD';

    public function __construct(
        #[\SensitiveParameter]
        #[Autowire('%env(CONTENT_AI_API_KEY)%')]
        private string $apiKey,
        #[Autowire('%env(CONTENT_AI_MODEL)%')]
        private string $model,
        #[Autowire('%env(CONTENT_AI_BASE_URL)%')]
        private string $baseUrl,
        #[Autowire('%env(CONTENT_AI_MAX_OUTPUT_TOKENS)%')]
        private string $maxOutputTokens,
        #[Autowire('%env(CONTENT_AI_CALLS_PER_RUN)%')]
        private string $callsPerRun,
        #[Autowire('%env(CONTENT_AI_CALLS_PER_DAY)%')]
        private string $callsPerDay,
        #[Autowire('%env(CONTENT_NEWS_PER_RUN)%')]
        private string $newsPerRun,
        #[Autowire('%env(CONTENT_NEWS_PER_GAME_DAY)%')]
        private string $newsPerGameDay,
        #[Autowire('%env(CONTENT_SOURCES_STUB_URL)%')]
        private string $sourcesStubUrl,
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    public function settings(): AiSettings
    {
        $errors = [];
        $prod = self::PROD === $this->environment;

        $key = trim($this->apiKey);
        if ('' !== $key && 1 !== preg_match('/^[^\s\x00-\x1F\x7F]{1,500}$/uD', $key)) {
            $errors[] = 'CONTENT_AI_API_KEY must be up to 500 characters without spaces and control characters.';
        }

        $model = trim($this->model);
        if ('' === $model) {
            $model = AiSettings::DEFAULT_MODEL;
        } elseif (1 !== preg_match('/^[a-z0-9][a-z0-9.-]{0,99}$/D', $model)) {
            $errors[] = 'CONTENT_AI_MODEL must be lowercase latin letters, digits, "." and "-", up to 100 characters.';
            $model = AiSettings::DEFAULT_MODEL;
        }

        $baseUrl = rtrim(trim($this->baseUrl), '/');
        if ('' === $baseUrl) {
            $baseUrl = AiSettings::DEFAULT_BASE_URL;
        } elseif ($prod && AiSettings::DEFAULT_BASE_URL !== $baseUrl) {
            $errors[] = \sprintf('CONTENT_AI_BASE_URL must be %s or empty when APP_ENV is prod.', AiSettings::DEFAULT_BASE_URL);
        } elseif (1 !== preg_match(self::ADDRESS_PATTERN, $baseUrl)) {
            $errors[] = 'CONTENT_AI_BASE_URL must be http(s)://host[:port] without a path, query or login.';
        }

        $stubUrl = rtrim(trim($this->sourcesStubUrl), '/');
        if ('' !== $stubUrl && $prod) {
            $errors[] = 'CONTENT_SOURCES_STUB_URL must be empty when APP_ENV is prod.';
        } elseif ('' !== $stubUrl && 1 !== preg_match(self::ADDRESS_PATTERN, $stubUrl)) {
            $errors[] = 'CONTENT_SOURCES_STUB_URL must be http(s)://host[:port] without a path, query or login.';
        }

        return new AiSettings(
            '' === $key ? null : $key,
            $model,
            $baseUrl,
            $this->integer('CONTENT_AI_MAX_OUTPUT_TOKENS', $this->maxOutputTokens, AiSettings::DEFAULT_MAX_OUTPUT_TOKENS, 1000, 4000, $errors),
            $this->integer('CONTENT_AI_CALLS_PER_RUN', $this->callsPerRun, AiSettings::DEFAULT_CALLS_PER_RUN, 1, 50, $errors),
            $this->integer('CONTENT_AI_CALLS_PER_DAY', $this->callsPerDay, AiSettings::DEFAULT_CALLS_PER_DAY, 1, 500, $errors),
            $this->integer('CONTENT_NEWS_PER_RUN', $this->newsPerRun, AiSettings::DEFAULT_NEWS_PER_RUN, 1, 50, $errors),
            $this->integer('CONTENT_NEWS_PER_GAME_DAY', $this->newsPerGameDay, AiSettings::DEFAULT_NEWS_PER_GAME_DAY, 1, 20, $errors),
            '' === $stubUrl ? null : $stubUrl,
            $errors,
        );
    }

    /**
     * @param list<string> $errors
     */
    private function integer(string $name, string $value, int $default, int $min, int $max, array &$errors): int
    {
        $value = trim($value);

        if ('' === $value) {
            return $default;
        }

        if (1 !== preg_match('/^\d{1,9}$/D', $value) || (int) $value < $min || (int) $value > $max) {
            $errors[] = \sprintf('%s must be an integer from %d to %d.', $name, $min, $max);

            return $default;
        }

        return (int) $value;
    }
}
