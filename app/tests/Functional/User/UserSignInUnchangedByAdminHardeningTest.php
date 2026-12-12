<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Tests\Functional\ApiTestCase;

/**
 * T-079 changes only the administration panel: site users keep 8-character passwords and have no per-account delay.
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

    public function testManyFailuresFromDifferentAddressesDoNotDelayAUser(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => self::EMAIL, 'password' => 'player-password']);
        self::assertResponseStatusCodeSame(201);

        for ($i = 1; $i <= 12; ++$i) {
            $this->signIn('198.51.100.'.$i, 'wrong-password');
            self::assertResponseStatusCodeSame(401);
        }

        $this->signIn('198.51.100.13', 'player-password');
        self::assertResponseIsSuccessful();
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
