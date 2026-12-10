<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;

final class AdminManagementTest extends CatalogAdminTestCase
{
    public function testAdministratorManagesAccounts(): void
    {
        $root = $this->administratorToken();

        $this->request('POST', '/api/v1/admin/admins', ['email' => 'writer@example.com', 'password' => 'writer-password', 'role' => 'editor'], $root);
        self::assertResponseStatusCodeSame(201);
        $writerId = $this->intAt($this->data(), 'id');

        $this->request('POST', '/api/v1/admin/admins', ['email' => 'WRITER@example.com', 'password' => 'writer-password', 'role' => 'editor'], $root);
        self::assertResponseStatusCodeSame(409);

        $this->request('GET', '/api/v1/admin/admins', token: $root);
        self::assertSame(['editor@example.com', 'root@example.com', 'writer@example.com'], array_column($this->data(), 'email'));

        $this->request('POST', '/api/v1/admin/auth/login', ['email' => 'writer@example.com', 'password' => 'writer-password']);
        $writerToken = $this->stringAt($this->data(), 'access_token');

        $this->request('PUT', '/api/v1/admin/admins/'.$writerId, ['role' => 'administrator', 'password' => 'new-writer-password'], $root);
        self::assertResponseIsSuccessful();
        self::assertSame('administrator', $this->data()['role']);

        $this->request('GET', '/api/v1/admin/auth/me', token: $writerToken);
        self::assertResponseStatusCodeSame(401, 'A new password signs the admin out.');

        $this->request('DELETE', '/api/v1/admin/admins/'.$writerId, token: $root);
        self::assertResponseStatusCodeSame(204);
    }

    public function testEditorsCannotManageAccounts(): void
    {
        $this->admin('GET', '/api/v1/admin/admins');

        self::assertResponseStatusCodeSame(403);
        self::assertSame('forbidden', $this->errorCode());
    }

    public function testLastAdministratorAndOwnAccountAreProtected(): void
    {
        $root = $this->administratorToken();
        $this->request('GET', '/api/v1/admin/auth/me', token: $root);
        $rootId = $this->intAt($this->data(), 'id');

        $this->request('DELETE', '/api/v1/admin/admins/'.$rootId, token: $root);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('cannot_delete_self', $this->errorCode());

        $this->request('PUT', '/api/v1/admin/admins/'.$rootId, ['role' => 'editor'], $root);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('last_administrator', $this->errorCode());
    }
}
