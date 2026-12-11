<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Tests\Functional\ApiTestCase;

final class UserAuthTest extends ApiTestCase
{
    private const string EMAIL = 'player@example.com';
    private const string PASSWORD = 'secret-password';

    public function testRegisterReturnsCreatedUser(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => ' Player@Example.com ', 'password' => self::PASSWORD]);

        self::assertResponseStatusCodeSame(201);
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null);
        self::assertSame(1, $json['data']['id']);
        self::assertSame(self::EMAIL, $json['data']['email']);
        self::assertArrayHasKey('created_at', $json['data']);
        self::assertArrayNotHasKey('password', $json['data']);
    }

    public function testRegisterRejectsAlreadyRegisteredEmailCaseInsensitively(): void
    {
        $this->register();

        $this->request('POST', '/api/v1/auth/register', ['email' => 'PLAYER@example.com', 'password' => self::PASSWORD]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('email_already_registered', $this->errorCode());
    }

    public function testRegisterReturnsViolationsForInvalidPayload(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => 'not-an-email', 'password' => 'short']);

        self::assertResponseStatusCodeSame(422);
        $json = $this->json();
        self::assertIsArray($json['error'] ?? null);
        self::assertSame('validation_failed', $json['error']['code']);
        self::assertIsArray($json['error']['violations']);
        self::assertSame(['email', 'password'], array_column($json['error']['violations'], 'field'));
    }

    public function testValidationMessagesFollowAcceptLanguage(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => 'not-an-email', 'password' => self::PASSWORD], headers: ['Accept-Language' => 'en']);

        self::assertResponseHeaderSame('Content-Language', 'en');
        $english = $this->json();

        $this->request('POST', '/api/v1/auth/register', ['email' => 'not-an-email', 'password' => self::PASSWORD], headers: ['Accept-Language' => 'ru']);

        self::assertResponseHeaderSame('Content-Language', 'ru');
        self::assertNotSame($english, $this->json());
    }

    public function testLoginReturnsBearerToken(): void
    {
        $this->register();

        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);

        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null);
        self::assertIsString($json['data']['access_token']);
        self::assertSame(64, \strlen($json['data']['access_token']));
        self::assertSame('Bearer', $json['data']['token_type']);
        self::assertArrayHasKey('expires_at', $json['data']);
    }

    public function testLoginRejectsWrongPasswordAndUnknownEmailTheSameWay(): void
    {
        $this->register();

        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => 'wrong-password']);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_credentials', $this->errorCode());
        $wrongPasswordBody = $this->client->getResponse()->getContent();

        $this->request('POST', '/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_credentials', $this->errorCode());
        self::assertSame($wrongPasswordBody, $this->client->getResponse()->getContent());
    }

    public function testMeReturnsCurrentUser(): void
    {
        $this->register();
        $token = $this->login();

        $this->request('GET', '/api/v1/auth/me', token: $token);

        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null);
        self::assertSame(self::EMAIL, $json['data']['email']);
    }

    public function testMeRequiresAuthentication(): void
    {
        $this->request('GET', '/api/v1/auth/me');

        self::assertResponseStatusCodeSame(401);
        self::assertSame('unauthorized', $this->errorCode());
    }

    public function testUnknownTokenIsRejected(): void
    {
        $this->request('GET', '/api/v1/auth/me', token: str_repeat('a', 64));

        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_token', $this->errorCode());
    }

    public function testExpiredTokenIsRejected(): void
    {
        $this->register();
        $token = $this->login();
        $this->connection()->executeStatement("UPDATE user_access_tokens SET expires_at = NOW() - INTERVAL '1 second'");

        $this->request('GET', '/api/v1/auth/me', token: $token);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_token', $this->errorCode());
    }

    public function testBlockedUserCanNeitherLoginNorUseIssuedToken(): void
    {
        $this->register();
        $token = $this->login();
        $this->connection()->executeStatement('UPDATE users SET is_blocked = TRUE');

        $this->request('GET', '/api/v1/auth/me', token: $token);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('account_blocked', $this->errorCode());

        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('account_blocked', $this->errorCode());
    }

    public function testLogoutRevokesOnlyCurrentToken(): void
    {
        $this->register();
        $first = $this->login();
        $second = $this->login();

        $this->request('POST', '/api/v1/auth/logout', token: $first);
        self::assertResponseStatusCodeSame(204);

        $this->request('GET', '/api/v1/auth/me', token: $first);
        self::assertResponseStatusCodeSame(401);

        $this->request('GET', '/api/v1/auth/me', token: $second);
        self::assertResponseIsSuccessful();
    }

    public function testChangePasswordRejectsWrongCurrentPassword(): void
    {
        $this->register();
        $token = $this->login();

        $this->request('POST', '/api/v1/auth/password', ['current_password' => 'wrong-password', 'new_password' => 'new-secret-password'], $token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_current_password', $this->errorCode());
    }

    public function testViolationFieldsUseApiFieldNames(): void
    {
        $this->register();
        $token = $this->login();

        $this->request('POST', '/api/v1/auth/password', ['current_password' => self::PASSWORD, 'new_password' => 'short'], $token);

        self::assertResponseStatusCodeSame(422);
        $json = $this->json();
        self::assertIsArray($json['error'] ?? null);
        self::assertIsArray($json['error']['violations']);
        self::assertSame(['new_password'], array_column($json['error']['violations'], 'field'));
    }

    public function testChangePasswordKeepsCurrentTokenAndRevokesOthers(): void
    {
        $this->register();
        $current = $this->login();
        $other = $this->login();

        $this->request('POST', '/api/v1/auth/password', ['current_password' => self::PASSWORD, 'new_password' => 'new-secret-password'], $current);
        self::assertResponseStatusCodeSame(204);

        $this->request('GET', '/api/v1/auth/me', token: $current);
        self::assertResponseIsSuccessful();

        $this->request('GET', '/api/v1/auth/me', token: $other);
        self::assertResponseStatusCodeSame(401);

        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(401);

        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => 'new-secret-password']);
        self::assertResponseIsSuccessful();
    }

    public function testLoginIsRateLimited(): void
    {
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => 'wrong-password']);
            self::assertResponseStatusCodeSame(401);
        }

        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => 'wrong-password']);

        self::assertResponseStatusCodeSame(429);
        self::assertSame('too_many_requests', $this->errorCode());
        self::assertResponseHasHeader('Retry-After');
    }

    public function testUnknownApiRouteReturnsJsonError(): void
    {
        $this->request('GET', '/api/v1/unknown');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('not_found', $this->errorCode());
    }

    private function register(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
    }

    private function login(): string
    {
        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null);
        self::assertIsString($json['data']['access_token']);

        return $json['data']['access_token'];
    }
}
