<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Tests\Functional\ApiTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateAdminCommandTest extends ApiTestCase
{
    public function testCreatesAdminThatCanLogIn(): void
    {
        $tester = $this->commandTester();
        $tester->setInputs(['admin-password']);

        $tester->execute(['email' => 'root@example.com', '--role' => 'administrator']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());

        $this->request('POST', '/api/v1/admin/auth/login', ['email' => 'root@example.com', 'password' => 'admin-password']);
        self::assertResponseIsSuccessful();
    }

    public function testIgnoresByteOrderMarkOfPipedPassword(): void
    {
        $tester = $this->commandTester();
        $tester->setInputs(["\u{FEFF}admin-password"]);

        $tester->execute(['email' => 'root@example.com', '--role' => 'administrator']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->request('POST', '/api/v1/admin/auth/login', ['email' => 'root@example.com', 'password' => 'admin-password']);
        self::assertResponseIsSuccessful();
    }

    public function testRejectsUnknownRole(): void
    {
        $tester = $this->commandTester();

        $tester->execute(['email' => 'root@example.com', '--role' => 'owner']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
    }

    public function testRejectsShortPassword(): void
    {
        $tester = $this->commandTester();
        $tester->setInputs(['short']);

        $tester->execute(['email' => 'root@example.com', '--role' => 'editor']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
    }

    public function testPasswordNeedsTwelveCharacters(): void
    {
        $tester = $this->commandTester();
        $tester->setInputs(['abcdefghijk']);
        $tester->execute(['email' => 'root@example.com', '--role' => 'administrator']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('Invalid password', $tester->getDisplay());
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM admin_users'));

        $tester = $this->commandTester();
        $tester->setInputs(['abcdefghijkl']);
        $tester->execute(['email' => 'root@example.com', '--role' => 'administrator']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
    }

    public function testRejectsDuplicateEmail(): void
    {
        $first = $this->commandTester();
        $first->setInputs(['admin-password']);
        $first->execute(['email' => 'root@example.com', '--role' => 'administrator']);

        $second = $this->commandTester();
        $second->setInputs(['admin-password']);
        $second->execute(['email' => 'ROOT@example.com', '--role' => 'editor']);

        self::assertSame(Command::FAILURE, $second->getStatusCode());
    }

    private function commandTester(): CommandTester
    {
        $kernel = $this->client->getKernel();

        return new CommandTester((new Application($kernel))->find('app:admin:create'));
    }
}
