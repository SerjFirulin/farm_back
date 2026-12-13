<?php

declare(strict_types=1);

namespace App\Tests\Unit\Admin;

use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminRole;
use App\Feedback\Domain\Model\FeedbackMessage;
use App\Feedback\Domain\Model\FeedbackStatus;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

final class AdminTest extends TestCase
{
    public function testEmailIsTrimmedAndLowercased(): void
    {
        self::assertSame('root@example.com', Admin::normalizeEmail("  Root@Example.COM \n"));
        self::assertSame('админ@пример.рф', Admin::normalizeEmail('АДМИН@Пример.рф'));
        self::assertSame('root@example.com', $this->admin()->email());
    }

    public function testRoleAndPasswordCanBeChanged(): void
    {
        $admin = $this->admin();

        $admin->changeRole(AdminRole::Administrator, new \DateTimeImmutable('2026-01-02'));
        $admin->changePasswordHash('new-hash', new \DateTimeImmutable('2026-01-03'));

        self::assertSame(AdminRole::Administrator, $admin->role());
        self::assertSame('new-hash', $admin->passwordHash());
        self::assertEquals(new \DateTimeImmutable('2026-01-01'), $admin->createdAt());
    }

    public function testIdIsUnavailableBeforePersisting(): void
    {
        $this->expectException(\LogicException::class);

        $this->admin()->id();
    }

    public function testRolesAreKnownByTheirApiValues(): void
    {
        foreach (AdminRole::cases() as $role) {
            self::assertSame($role, AdminRole::from($role->value));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownRoles(): iterable
    {
        yield 'other case' => ['Administrator'];
        yield 'upper case' => ['EDITOR'];
        yield 'unknown' => ['owner'];
        yield 'empty' => [''];
    }

    public function testUnknownRoleIsNotAccepted(): void
    {
        foreach (self::unknownRoles() as $case => $arguments) {
            try {
                $this->checkUnknownRoleIsNotAccepted(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkUnknownRoleIsNotAccepted(string $value): void
    {
        self::assertNull(AdminRole::tryFrom($value));
    }

    public function testFeedbackMessageIsNormalizedAndStartsAsNew(): void
    {
        $created = new \DateTimeImmutable('2026-03-01 12:00:00');
        $message = new FeedbackMessage('  User@Example.com ', "  Subject \n", "\n Text of the message \n", $created);

        self::assertSame('user@example.com', $message->email());
        self::assertSame('Subject', $message->subject());
        self::assertSame('Text of the message', $message->message());
        self::assertSame(FeedbackStatus::New, $message->status());
        self::assertEquals($created, $message->createdAt());
        self::assertEquals($created, $message->updatedAt());
    }

    public function testFeedbackStatusChangeTouchesUpdateTime(): void
    {
        $created = new \DateTimeImmutable('2026-03-01 12:00:00');
        $later = $created->modify('+2 hours');
        $message = new FeedbackMessage('user@example.com', 'Subject', 'Text', $created);

        $message->changeStatus(FeedbackStatus::Processed, $later);

        self::assertSame(FeedbackStatus::Processed, $message->status());
        self::assertEquals($later, $message->updatedAt());
        self::assertEquals($created, $message->createdAt());
        self::assertSame(['new', 'processed', 'closed'], FeedbackStatus::values());
    }

    public function testFeedbackMessageIdIsUnavailableBeforePersisting(): void
    {
        $this->expectException(\LogicException::class);

        (new FeedbackMessage('user@example.com', 'Subject', 'Text', new \DateTimeImmutable()))->id();
    }

    private function admin(): Admin
    {
        return new Admin('Root@Example.com', 'hash', AdminRole::Editor, new \DateTimeImmutable('2026-01-01'));
    }
}
