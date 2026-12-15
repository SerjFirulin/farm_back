<?php

declare(strict_types=1);

namespace App\Tests\Functional\Feedback;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Monolog\Handler\HandlerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Symfony\Component\Mime\Email;

final class FeedbackTest extends CatalogAdminTestCase
{
    public function testMessageIsStoredAndAdministrationIsNotified(): void
    {
        $this->request('PUT', '/api/v1/admin/settings', ['feedback_emails' => ['owner@example.com', 'manager@example.com']], $this->administratorToken());

        $this->request('POST', '/api/v1/feedback', ['email' => 'Player@Example.com', 'subject' => 'Размещение', 'message' => 'Хочу разместить сервер']);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(['accepted' => true], $this->data());
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'to', 'owner@example.com');
        self::assertEmailAddressContains($email, 'reply-to', 'player@example.com');
        self::assertEmailTextBodyContains($email, 'Хочу разместить сервер');

        $this->admin('GET', '/api/v1/admin/feedback?status=new');
        self::assertSame(['player@example.com'], array_column($this->data(), 'email'));
    }

    public function testWithoutRecipientsNothingIsSent(): void
    {
        $this->request('POST', '/api/v1/feedback', ['email' => 'player@example.com', 'subject' => 'Вопрос', 'message' => 'Текст']);

        self::assertResponseStatusCodeSame(202);
        self::assertQueuedEmailCount(0);
    }

    public function testWithoutRecipientsEachMessageLeavesWarningWithItsIdOnly(): void
    {
        $ids = [];

        foreach (['Первое обращение', 'Второе обращение'] as $text) {
            $this->feedbackLog()->clear();
            $this->request('POST', '/api/v1/feedback', ['email' => 'player@example.com', 'subject' => 'Вопрос', 'message' => $text]);
            self::assertResponseStatusCodeSame(202);
            self::assertSame(['accepted' => true], $this->data());

            $records = $this->feedbackLog()->getRecords();
            self::assertCount(1, $records, 'Each message leaves its own warning.');
            $record = $records[0];
            self::assertSame(Level::Warning, $record->level);
            self::assertSame('feedback', $record->channel);
            self::assertSame(['feedback_id'], array_keys($record->context));
            $ids[] = $record->context['feedback_id'];

            $logged = $record->message.json_encode($record->context, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
            self::assertStringNotContainsString('player@example.com', $logged);
            self::assertStringNotContainsString($text, $logged);
            self::assertStringNotContainsString('Вопрос', $logged);
        }

        $this->admin('GET', '/api/v1/admin/feedback');
        $stored = array_column($this->data(), 'id');
        sort($stored);
        self::assertSame($stored, $ids);
        self::assertQueuedEmailCount(0);
    }

    public function testWithRecipientsNoWarningIsLogged(): void
    {
        $this->request('PUT', '/api/v1/admin/settings', ['feedback_emails' => ['owner@example.com']], $this->administratorToken());

        $this->feedbackLog()->clear();
        $this->request('POST', '/api/v1/feedback', ['email' => 'player@example.com', 'subject' => 'Вопрос', 'message' => 'Текст']);

        self::assertResponseStatusCodeSame(202);
        self::assertQueuedEmailCount(1);
        self::assertSame([], $this->feedbackLog()->getRecords());
    }

    public function testHoneypotSubmissionsAreDroppedSilently(): void
    {
        $this->request('POST', '/api/v1/feedback', ['email' => 'bot@example.com', 'subject' => 'Buy', 'message' => 'Spam', 'website' => 'http://spam.example']);

        self::assertResponseStatusCodeSame(202);
        $this->admin('GET', '/api/v1/admin/feedback');
        self::assertSame([], $this->data());
    }

    public function testValidationAndRateLimit(): void
    {
        $this->request('POST', '/api/v1/feedback', ['email' => 'not-an-email', 'subject' => '', 'message' => ' ']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['email', 'subject', 'message'], $this->violationFields());

        for ($i = 1; $i <= 4; ++$i) {
            $this->request('POST', '/api/v1/feedback', ['email' => 'player@example.com', 'subject' => 'S', 'message' => 'M']);
            self::assertResponseStatusCodeSame(202);
        }

        $this->request('POST', '/api/v1/feedback', ['email' => 'player@example.com', 'subject' => 'S', 'message' => 'M']);
        self::assertResponseStatusCodeSame(429);
    }

    public function testRateLimitIsCountedPerIp(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->submitFrom('203.0.113.1');
            self::assertResponseStatusCodeSame(202);
        }

        $this->submitFrom('203.0.113.1');
        self::assertResponseStatusCodeSame(429);

        $this->submitFrom('203.0.113.2');
        self::assertResponseStatusCodeSame(202, 'Another IP has its own counter.');
    }

    public function testRateLimitIsSharedWithinIpv6Network(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->submitFrom('2001:db8:1:1::'.$i);
            self::assertResponseStatusCodeSame(202);
        }

        $this->submitFrom('2001:db8:1:1::ffff');
        self::assertResponseStatusCodeSame(429, 'The same /64 network shares the counter.');

        $this->submitFrom('2001:db8:1:2::1');
        self::assertResponseStatusCodeSame(202, 'Another /64 network has its own counter.');
    }

    public function testNullCharacterIsRejectedAndNothingIsStored(): void
    {
        $valid = ['email' => 'player@example.com', 'subject' => 'Вопрос', 'message' => 'Текст'];

        foreach (['subject', 'message'] as $field) {
            $this->request('POST', '/api/v1/feedback', [...$valid, $field => "before\0after"]);
            self::assertResponseStatusCodeSame(422);
            self::assertSame('validation_failed', $this->errorCode());
            self::assertSame([$field], $this->violationFields());
        }

        $this->admin('GET', '/api/v1/admin/feedback');
        self::assertSame([], $this->data());
        self::assertQueuedEmailCount(0);
    }

    public function testMultilineCyrillicTextIsStoredWhole(): void
    {
        $subject = 'Тема: размещение';
        $message = "Первая строка\r\n\r\n\tВторая строка\nТретья — с кириллицей";

        $this->request('POST', '/api/v1/feedback', ['email' => 'player@example.com', 'subject' => $subject, 'message' => $message]);
        self::assertResponseStatusCodeSame(202);

        $this->admin('GET', '/api/v1/admin/feedback');
        $stored = $this->first();
        self::assertSame($subject, $stored['subject']);
        self::assertSame($message, $stored['message']);
    }

    public function testNullCharacterInCommentIsRejectedAndMultilineTextIsStored(): void
    {
        $this->request('POST', '/api/v1/feedback', ['email' => 'player@example.com', 'subject' => 'Вопрос', 'message' => 'Текст']);
        $this->admin('GET', '/api/v1/admin/feedback');
        $id = $this->intAt($this->first(), 'id');

        $this->admin('POST', '/api/v1/admin/feedback/'.$id.'/comments', ['text' => "before\0after"]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['text'], $this->violationFields());

        $this->admin('GET', '/api/v1/admin/feedback/'.$id);
        self::assertSame([], $this->data()['comments'], 'No comment is created.');

        $text = "Первая строка\r\n\r\n\tВторая строка\nТретья — с кириллицей";
        $this->admin('POST', '/api/v1/admin/feedback/'.$id.'/comments', ['text' => $text]);
        self::assertResponseStatusCodeSame(201);
        $this->admin('GET', '/api/v1/admin/feedback/'.$id);
        $comments = $this->data()['comments'];
        self::assertIsArray($comments);
        $comment = $comments[0] ?? null;
        self::assertIsArray($comment);
        self::assertSame($text, $comment['text']);
    }

    public function testAdministrationProcessesMessages(): void
    {
        $this->request('POST', '/api/v1/feedback', ['email' => 'player@example.com', 'subject' => 'Вопрос', 'message' => 'Текст']);
        $this->admin('GET', '/api/v1/admin/feedback');
        $id = $this->intAt($this->first(), 'id');

        $this->admin('POST', '/api/v1/admin/feedback/'.$id.'/comments', ['text' => 'Связался в Telegram']);
        self::assertResponseStatusCodeSame(201);

        $this->admin('PUT', '/api/v1/admin/feedback/'.$id.'/status', ['status' => 'processed']);
        self::assertResponseIsSuccessful();
        $message = $this->data();
        self::assertSame('processed', $message['status']);
        self::assertIsArray($message['comments']);
        self::assertSame([['editor@example.com', 'Связался в Telegram']], array_map(
            static fn (mixed $comment): array => \is_array($comment) ? [$comment['author'] ?? null, $comment['text'] ?? null] : [],
            $message['comments'],
        ));

        $this->admin('GET', '/api/v1/admin/feedback?status=new');
        self::assertSame([], $this->data());

        $this->admin('PUT', '/api/v1/admin/feedback/'.$id.'/status', ['status' => 'archived']);
        self::assertResponseStatusCodeSame(422);
    }

    private function feedbackLog(): TestHandler
    {
        $handlers = array_values(array_filter(
            self::getContainer()->get('monolog.logger.feedback')->getHandlers(),
            static fn (HandlerInterface $handler): bool => $handler instanceof TestHandler,
        ));
        self::assertCount(1, $handlers, 'The test environment keeps feedback log records in memory.');

        return $handlers[0];
    }

    private function submitFrom(string $ip): void
    {
        $this->client->request('POST', '/api/v1/feedback', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => $ip,
        ], content: json_encode(['email' => 'player@example.com', 'subject' => 'S', 'message' => 'M'], \JSON_THROW_ON_ERROR));
    }
}
