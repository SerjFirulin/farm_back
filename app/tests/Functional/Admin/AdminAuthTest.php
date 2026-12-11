<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Admin\Application\CreateAdmin;
use App\Admin\Domain\Model\AdminRole;
use App\Tests\Functional\ApiTestCase;

final class AdminAuthTest extends ApiTestCase
{
    private const string EMAIL = 'editor@example.com';
    private const string PASSWORD = 'admin-password';

    public function testLoginAndMeReturnAdminWithRole(): void
    {
        $this->createAdmin(AdminRole::Editor);
        $token = $this->login();

        $this->request('GET', '/api/v1/admin/auth/me', token: $token);

        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null);
        self::assertSame(self::EMAIL, $json['data']['email']);
        self::assertSame('editor', $json['data']['role']);
    }

    public function testLoginRejectsWrongPassword(): void
    {
        $this->createAdmin(AdminRole::Administrator);

        $this->request('POST', '/api/v1/admin/auth/login', ['email' => self::EMAIL, 'password' => 'wrong-password']);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_credentials', $this->errorCode());
    }

    public function testLoginRejectsUnknownEmailLikeWrongPassword(): void
    {
        $this->createAdmin(AdminRole::Administrator);

        $this->request('POST', '/api/v1/admin/auth/login', ['email' => self::EMAIL, 'password' => 'wrong-password']);
        self::assertResponseStatusCodeSame(401);
        $wrongPasswordBody = $this->client->getResponse()->getContent();

        $this->request('POST', '/api/v1/admin/auth/login', ['email' => 'nobody@example.com', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_credentials', $this->errorCode());
        self::assertSame($wrongPasswordBody, $this->client->getResponse()->getContent());
    }

    public function testAdminEndpointsRequireAdminToken(): void
    {
        $this->request('GET', '/api/v1/admin/auth/me');
        self::assertResponseStatusCodeSame(401);
        self::assertSame('unauthorized', $this->errorCode());

        $this->request('POST', '/api/v1/auth/register', ['email' => 'player@example.com', 'password' => 'player-password']);
        $this->request('POST', '/api/v1/auth/login', ['email' => 'player@example.com', 'password' => 'player-password']);
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null);
        self::assertIsString($json['data']['access_token']);

        $this->request('GET', '/api/v1/admin/auth/me', token: $json['data']['access_token']);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_token', $this->errorCode());
    }

    public function testAdminTokenIsNotAcceptedByUserEndpoints(): void
    {
        $this->createAdmin(AdminRole::Administrator);
        $token = $this->login();

        $this->request('GET', '/api/v1/auth/me', token: $token);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_token', $this->errorCode());
    }

    public function testLogoutRevokesToken(): void
    {
        $this->createAdmin(AdminRole::Administrator);
        $token = $this->login();

        $this->request('POST', '/api/v1/admin/auth/logout', token: $token);
        self::assertResponseStatusCodeSame(204);

        $this->request('GET', '/api/v1/admin/auth/me', token: $token);
        self::assertResponseStatusCodeSame(401);
    }

    private function createAdmin(AdminRole $role): void
    {
        static::getContainer()->get(CreateAdmin::class)->create(self::EMAIL, self::PASSWORD, $role);
    }

    private function login(): string
    {
        $this->request('POST', '/api/v1/admin/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null);
        self::assertIsString($json['data']['access_token']);

        return $json['data']['access_token'];
    }
}
