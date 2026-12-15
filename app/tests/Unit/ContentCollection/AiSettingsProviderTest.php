<?php

declare(strict_types=1);

namespace App\Tests\Unit\ContentCollection;

use App\ContentCollection\Application\Ai\AiReadiness;
use App\ContentCollection\Application\Ai\AiSettingsProvider;
use App\ContentCollection\Domain\Model\SectionStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Variables of the environment of the sections "news" and "leagues" (T-166, contract, 6).
 */
final class AiSettingsProviderTest extends TestCase
{
    private const string KEY = 'sk-ant-test-0123456789-SECRET';

    public function testEmptyVariablesAreTheDefaultsAndNoKey(): void
    {
        $settings = self::provider([])->settings();

        self::assertSame(
            ['claude-haiku-5-5', 'https://api.anthropic.com', 4000, 8, 30, 5, 3, null, []],
            [$settings->model, $settings->baseUrl, $settings->maxOutputTokens, $settings->callsPerRun, $settings->callsPerDay, $settings->newsPerRun, $settings->newsPerGameDay, $settings->sourcesStubUrl, $settings->errors],
        );
        self::assertFalse($settings->hasKey());
        self::assertTrue($settings->isDefaultEndpoint());

        $blocked = AiReadiness::blockedResult($settings);
        self::assertNotNull($blocked);
        self::assertSame([SectionStatus::Skipped, 'ai_key_missing', 'Нет ключа ИИ-сервиса: раздел не работает. Ключ задаёт бизнес в настройках сервера', null], [
            $blocked->status, $blocked->reason?->code, $blocked->reason?->text, $blocked->detail,
        ]);
    }

    public function testValuesOfTheEnvironmentAreTaken(): void
    {
        $settings = self::provider([
            'apiKey' => ' '.self::KEY.' ',
            'model' => 'claude-sonnet-5',
            'baseUrl' => 'http://ai-stub:8080/',
            'maxOutputTokens' => '1000',
            'callsPerRun' => '50',
            'callsPerDay' => '500',
            'newsPerRun' => '1',
            'newsPerGameDay' => '20',
            'sourcesStubUrl' => 'http://feeds-stub:8081',
        ])->settings();

        self::assertSame([[], true, false], [$settings->errors, $settings->hasKey(), $settings->isDefaultEndpoint()]);
        self::assertSame(self::KEY, $settings->apiKey());
        self::assertSame(
            ['claude-sonnet-5', 'http://ai-stub:8080', 1000, 50, 500, 1, 20, 'http://feeds-stub:8081'],
            [$settings->model, $settings->baseUrl, $settings->maxOutputTokens, $settings->callsPerRun, $settings->callsPerDay, $settings->newsPerRun, $settings->newsPerGameDay, $settings->sourcesStubUrl],
        );
        self::assertNull(AiReadiness::blockedResult($settings));
    }

    /**
     * @return iterable<string, array{array<string, string>, non-empty-string, string}>
     */
    public static function wrongValues(): iterable
    {
        yield 'key with a space' => [['apiKey' => 'sk-ant one'], 'CONTENT_AI_API_KEY must be up to 500 characters without spaces and control characters.', 'sk-ant one'];
        yield 'key too long' => [['apiKey' => str_repeat('k', 501)], 'CONTENT_AI_API_KEY must be', str_repeat('k', 501)];
        yield 'model' => [['model' => 'Claude Haiku'], 'CONTENT_AI_MODEL must be', 'Claude Haiku'];
        yield 'address with a path' => [['baseUrl' => 'http://stub:8080/v1'], 'CONTENT_AI_BASE_URL must be http(s)://host[:port] without a path, query or login.', 'stub:8080/v1'];
        yield 'address with a login' => [['baseUrl' => 'https://user:secret@stub'], 'CONTENT_AI_BASE_URL must be', 'user:secret'];
        yield 'address not http' => [['baseUrl' => 'ftp://stub'], 'CONTENT_AI_BASE_URL must be', 'ftp://stub'];
        yield 'tokens over 4000' => [['maxOutputTokens' => '4001'], 'CONTENT_AI_MAX_OUTPUT_TOKENS must be an integer from 1000 to 4000.', '4001'];
        yield 'tokens under 1000' => [['maxOutputTokens' => '999'], 'CONTENT_AI_MAX_OUTPUT_TOKENS must be', '999'];
        yield 'calls per run over 50' => [['callsPerRun' => '51'], 'CONTENT_AI_CALLS_PER_RUN must be an integer from 1 to 50.', '51'];
        yield 'calls per run 0' => [['callsPerRun' => '0'], 'CONTENT_AI_CALLS_PER_RUN must be', 'CONTENT_AI_CALLS_PER_RUN=0'];
        yield 'calls per run not a number' => [['callsPerRun' => 'eight'], 'CONTENT_AI_CALLS_PER_RUN must be', 'eight'];
        yield 'calls per day' => [['callsPerDay' => '501'], 'CONTENT_AI_CALLS_PER_DAY must be an integer from 1 to 500.', '501'];
        yield 'news per run' => [['newsPerRun' => '-1'], 'CONTENT_NEWS_PER_RUN must be an integer from 1 to 50.', '-1'];
        yield 'news per game' => [['newsPerGameDay' => '21'], 'CONTENT_NEWS_PER_GAME_DAY must be an integer from 1 to 20.', '21'];
        yield 'feed stub' => [['sourcesStubUrl' => 'stub'], 'CONTENT_SOURCES_STUB_URL must be http(s)://host[:port] without a path, query or login.', 'stub'];
    }

    /**
     * @param array<string, string> $values
     * @param non-empty-string      $message
     */
    #[DataProvider('wrongValues')]
    public function testWrongValueFailsTheSectionsByTheNameOfTheVariableOnly(array $values, string $message, string $value): void
    {
        $settings = self::provider(['apiKey' => self::KEY, ...$values])->settings();

        self::assertFalse($settings->isValid());
        self::assertStringStartsWith($message, $settings->errors[0]);

        $blocked = AiReadiness::blockedResult($settings);
        self::assertNotNull($blocked);
        self::assertSame([SectionStatus::Failed, 'ai_config_invalid', 'Неверные настройки ИИ-сервиса или источников на сервере: раздел не работает, подробности ниже'], [
            $blocked->status, $blocked->reason?->code, $blocked->reason?->text,
        ]);
        self::assertIsString($blocked->detail);
        self::assertStringNotContainsString($value, $blocked->detail, 'The value is not shown.');
        self::assertStringNotContainsString(self::KEY, $blocked->detail);
    }

    public function testTheStubsCannotBeSwitchedOnInProduction(): void
    {
        $settings = self::provider(['apiKey' => self::KEY, 'baseUrl' => 'http://ai-stub:8080', 'sourcesStubUrl' => 'http://feeds-stub:8081'], 'prod')->settings();

        self::assertSame([
            'CONTENT_AI_BASE_URL must be https://api.anthropic.com or empty when APP_ENV is prod.',
            'CONTENT_SOURCES_STUB_URL must be empty when APP_ENV is prod.',
        ], $settings->errors);

        $default = self::provider(['apiKey' => self::KEY, 'baseUrl' => 'https://api.anthropic.com'], 'prod')->settings();
        self::assertSame([], $default->errors);
    }

    public function testTheKeyIsNotShownByADumpOfTheSettings(): void
    {
        $settings = self::provider(['apiKey' => self::KEY])->settings();

        self::assertStringNotContainsString(self::KEY, print_r($settings, true));
        self::assertStringNotContainsString(self::KEY, (string) json_encode($settings));
        self::assertSame('error *** at the end', $settings->withoutKey('error '.self::KEY.' at the end'));
    }

    /**
     * @param array<string, string> $values
     */
    private static function provider(array $values, string $environment = 'test'): AiSettingsProvider
    {
        return new AiSettingsProvider(
            $values['apiKey'] ?? '',
            $values['model'] ?? '',
            $values['baseUrl'] ?? '',
            $values['maxOutputTokens'] ?? '',
            $values['callsPerRun'] ?? '',
            $values['callsPerDay'] ?? '',
            $values['newsPerRun'] ?? '',
            $values['newsPerGameDay'] ?? '',
            $values['sourcesStubUrl'] ?? '',
            $environment,
        );
    }
}
