<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Admin\Application\CreateAdmin;
use App\Admin\Domain\Model\AdminRole;
use App\Tests\Functional\Catalog\CatalogAdminTestCase;

/**
 * T-079: a new or changed password of an administration panel account has at least 12 characters (not bytes);
 * existing shorter passwords keep working.
 */
final class AdminPasswordLengthTest extends CatalogAdminTestCase
{
    private const string ELEVEN = 'пароль-1234';
    private const string TWELVE = 'пароль-12345';

    public function testNewAccountPasswordNeedsTwelveCharacters(): void
    {
        $root = $this->administratorToken();

        $this->request('POST', '/api/v1/admin/admins', ['email' => 'writer@example.com', 'password' => self::ELEVEN, 'role' => 'editor'], $root);
        $this->assertPasswordRejected();

        $this->request('POST', '/api/v1/admin/admins', ['email' => 'chief@example.com', 'password' => self::ELEVEN, 'role' => 'administrator'], $root);
        $this->assertPasswordRejected();

        $this->request('GET', '/api/v1/admin/admins', token: $root);
        self::assertSame(['editor@example.com', 'root@example.com'], array_column($this->data(), 'email'));

        $this->request('POST', '/api/v1/admin/admins', ['email' => 'writer@example.com', 'password' => self::TWELVE, 'role' => 'editor'], $root);
        self::assertResponseStatusCodeSame(201);

        $this->request('POST', '/api/v1/admin/auth/login', ['email' => 'writer@example.com', 'password' => self::TWELVE]);
        self::assertResponseIsSuccessful();
    }

    public function testChangedPasswordNeedsTwelveCharactersWhileOldShortPasswordStillSignsIn(): void
    {
        $root = $this->administratorToken();
        $writer = static::getContainer()->get(CreateAdmin::class)->create('writer@example.com', 'old-pass', AdminRole::Editor);

        $this->request('PUT', '/api/v1/admin/admins/'.$writer->id(), ['role' => 'administrator', 'password' => self::ELEVEN], $root);
        $this->assertPasswordRejected();

        $this->request('GET', '/api/v1/admin/admins/'.$writer->id(), token: $root);
        self::assertSame('editor', $this->data()['role'], 'Nothing is changed by a rejected request.');

        $this->request('POST', '/api/v1/admin/auth/login', ['email' => 'writer@example.com', 'password' => 'old-pass']);
        self::assertResponseIsSuccessful('An existing 8-character password still signs in.');

        $this->request('PUT', '/api/v1/admin/admins/'.$writer->id(), ['role' => 'administrator'], $root);
        self::assertResponseIsSuccessful('The role changes without a new password.');
        self::assertSame('administrator', $this->data()['role']);

        $this->request('PUT', '/api/v1/admin/admins/'.$writer->id(), ['role' => 'administrator', 'password' => self::TWELVE], $root);
        self::assertResponseIsSuccessful();
    }

    private function assertPasswordRejected(): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        $json = $this->json();
        self::assertIsArray($json['error']);
        self::assertIsArray($json['error']['violations']);
        self::assertSame(['password'], array_column($json['error']['violations'], 'field'));
    }
}
