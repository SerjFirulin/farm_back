<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Tests\Functional\ApiTestCase;

/**
 * T-079 changes only the administration panel: site users keep 8-character passwords.
 * T-092 adds the per-account delay for site users (details in UserSignInThrottleTest).
 */
final class UserSignInUnchangedByAdminHardeningTest extends ApiTestCase
{
    private const string EMAIL = 'player@example.com';

    public function testEightCharacterPasswordsAreAcceptedForRegistrationAndChange(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => self::EMAIL, 'password' => 'pass-123']);
        self::assertResponseStatusCodeSame(201);

        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => 'pass-123']);
        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null);
        self::assertIsString($json['data']['access_token']);

        $this->request('POST', '/api/v1/auth/password', ['current_password' => 'pass-123', 'new_password' => 'pass-456'], $json['data']['access_token']);
        self::assertResponseIsSuccessful();
    }

    /**
     * Before T-092 a user was never delayed; now the tenth failure from any address delays the next attempt.
     */
    public function testManyFailuresFromDifferentAddressesDelayAUser(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => self::EMAIL, 'password' => 'player-password']);
        self::assertResponseStatusCodeSame(201);

        for ($i = 1; $i <= 10; ++$i) {
            $this->signIn('198.51.100.'.$i, 'wrong-password');
            self::assertResponseStatusCodeSame(401);
        }

        $this->signIn('198.51.100.11', 'player-password');
        self::assertResponseStatusCodeSame(429);
        self::assertSame('too_many_requests', $this->errorCode());
    }

    private function signIn(string $clientIp, string $password): void
    {
        $this->client->request(
            'POST',
            '/api/v1/auth/login',
            server: [
                'REMOTE_ADDR' => '10.0.0.10',
                'HTTP_X_FORWARDED_FOR' => $clientIp,
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode(['email' => self::EMAIL, 'password' => $password], \JSON_THROW_ON_ERROR),
        );
    }
}
