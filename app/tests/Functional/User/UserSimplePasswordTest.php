<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Admin\Application\CreateAdmin;
use App\Admin\Domain\Model\AdminRole;
use App\Tests\Functional\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-092: a new password of a site user must not be easily guessed (analyst document, section 4; criterion K2).
 * The password reset uses the same NewUserPassword rule, see PasswordResetTest.
 */
final class UserSimplePasswordTest extends ApiTestCase
{
    private const string EMAIL = 'player@example.com';
    private const string PASSWORD = 'player-password';
    private const string RU_MESSAGE = 'Пароль слишком простой. Не используйте повторы, последовательности (12345678, abcdefgh) и распространённые пароли.';
    private const string EN_MESSAGE = 'This password is too easy to guess. Avoid repeats, sequences (12345678, abcdefgh) and common passwords.';

    /**
     * @return iterable<string, array{string}>
     */
    public static function simplePasswords(): iterable
    {
        foreach (['12345678', 'aaaaaaaa', 'password', 'PASSWORD', 'Pass Word', 'password2026', 'qwerty123', '87654321', '12121212',
            '1234567890', 'abcdefgh', 'йцукенгш', '１２３４５６７８', '        '] as $password) {
            yield $password => [$password];
        }
    }

    #[DataProvider('simplePasswords')]
    public function testRegistrationRejectsSimplePassword(string $password): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => self::EMAIL, 'password' => $password], headers: ['Accept-Language' => 'ru']);

        $this->assertTooSimple('password', self::RU_MESSAGE);
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM users'));
    }

    #[DataProvider('simplePasswords')]
    public function testPasswordChangeRejectsSimplePassword(string $password): void
    {
        $token = $this->registerAndSignIn();

        $this->request('POST', '/api/v1/auth/password', ['current_password' => self::PASSWORD, 'new_password' => $password], $token, ['Accept-Language' => 'ru']);

        $this->assertTooSimple('new_password', self::RU_MESSAGE);
        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertResponseIsSuccessful('The password is not changed.');
        $this->request('GET', '/api/v1/auth/me', token: $token);
        self::assertResponseIsSuccessful('The session is kept.');
    }

    public function testMessageFollowsAcceptLanguage(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => self::EMAIL, 'password' => '12345678'], headers: ['Accept-Language' => 'en']);
        $this->assertTooSimple('password', self::EN_MESSAGE);

        $this->request('POST', '/api/v1/auth/register', ['email' => self::EMAIL, 'password' => '12345678'], headers: ['Accept-Language' => 'ru']);
        $this->assertTooSimple('password', self::RU_MESSAGE);
    }

    public function testStrongPasswordsAreAccepted(): void
    {
        foreach (['kotik-na-okne', 'Zx7!pLm2q', '12345678a!', 'pass1234'] as $i => $password) {
            $this->request('POST', '/api/v1/auth/register', ['email' => 'player'.$i.'@example.com', 'password' => $password]);
            self::assertResponseStatusCodeSame(201, $password);
        }

        $token = $this->registerAndSignIn();
        $this->request('POST', '/api/v1/auth/password', ['current_password' => self::PASSWORD, 'new_password' => 'Zx7!pLm2q'], $token);
        self::assertResponseStatusCodeSame(204);
    }

    public function testShortPasswordGetsOnlyTheLengthError(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => self::EMAIL, 'password' => '1234567']);

        self::assertResponseStatusCodeSame(422);
        $violations = $this->violations();
        self::assertCount(1, $violations);
        self::assertSame('password', $violations[0]['field']);
        self::assertArrayNotHasKey('code', $violations[0], 'Only documented codes are returned.');
    }

    public function testSimpleNewPasswordIsReportedBeforeTheCurrentPasswordIsChecked(): void
    {
        $token = $this->registerAndSignIn();

        $this->request('POST', '/api/v1/auth/password', ['current_password' => 'wrong-password', 'new_password' => '12345678'], $token, ['Accept-Language' => 'ru']);

        $this->assertTooSimple('new_password', self::RU_MESSAGE);
    }

    public function testAdministratorPasswordsAreNotCheckedForSimplicity(): void
    {
        static::getContainer()->get(CreateAdmin::class)->create('root@example.com', '123456789012', AdminRole::Administrator);

        $this->request('POST', '/api/v1/admin/auth/login', ['email' => 'root@example.com', 'password' => '123456789012']);
        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null);
        self::assertIsString($json['data']['access_token']);

        $this->request('POST', '/api/v1/admin/admins', ['email' => 'editor@example.com', 'password' => 'aaaaaaaaaaaa', 'role' => 'editor'], $json['data']['access_token']);
        self::assertResponseStatusCodeSame(201);
    }

    private function registerAndSignIn(): string
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null);
        self::assertIsString($json['data']['access_token']);

        return $json['data']['access_token'];
    }

    private function assertTooSimple(string $field, string $message): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame([['field' => $field, 'message' => $message, 'code' => 'password_too_simple']], $this->violations());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function violations(): array
    {
        $json = $this->json();
        self::assertIsArray($json['error'] ?? null);
        self::assertIsList($json['error']['violations'] ?? null);

        /** @var list<array<string, mixed>> $violations */
        $violations = $json['error']['violations'];

        return $violations;
    }
}
