<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use App\User\Presentation\Scheduler\RemoveExpiredUserTokensMessage;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Mime\Email;

final class PasswordResetTest extends CatalogAdminTestCase
{
    private const string EMAIL = 'player@example.com';
    private const string PASSWORD = 'player-password';
    private const string NEW_PASSWORD = 'kotik-na-okne';
    private const string REQUEST = '/api/v1/auth/password-reset';
    private const string CONFIRM = '/api/v1/auth/password-reset/confirm';

    private string $administrator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->administrator = $this->administratorToken();
    }

    public function testActiveUserGetsEmailWithLinkToSite(): void
    {
        $this->configureSite();
        $this->register();

        $this->request('POST', self::REQUEST, ['email' => ' Player@Example.COM '], headers: ['Accept-Language' => 'ru']);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(['accepted' => true], $this->data());
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        self::assertSame(1, $this->queuedMessageCount());
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM user_password_reset_tokens'), 'The worker creates the token.');

        $this->processQueue();

        self::assertEmailCount(1);
        $email = $this->lastEmail();
        self::assertEmailAddressContains($email, 'to', self::EMAIL);
        self::assertSame('Восстановление пароля — Топ серверов', $email->getSubject());
        self::assertEmailTextBodyContains($email, 'Кто-то запросил восстановление пароля для аккаунта player@example.com на сайте Топ серверов.');
        self::assertMatchesRegularExpression('~^https://example\.com/ru/reset-password#token=[0-9a-f]{64}$~m', (string) $email->getTextBody());

        $this->request('POST', self::REQUEST, ['email' => self::EMAIL], headers: ['Accept-Language' => 'en']);
        $this->processQueue();

        $email = $this->lastEmail();
        self::assertSame('Password reset — Server Top', $email->getSubject());
        self::assertMatchesRegularExpression('~^https://example\.com/en/reset-password#token=[0-9a-f]{64}$~m', (string) $email->getTextBody());

        self::assertSame(1, $this->connection()->fetchOne('SELECT COUNT(*) FROM user_password_reset_tokens'), 'Only the last link is kept.');
        $storedHash = $this->connection()->fetchOne('SELECT token_hash FROM user_password_reset_tokens');
        self::assertSame(hash('sha256', $this->tokenFrom($email)), $storedHash, 'Only the hash of the token is stored.');
    }

    public function testQueueNeverHoldsTheTokenOrTheLink(): void
    {
        $this->configureSite();
        $this->register();

        $this->request('POST', self::REQUEST, ['email' => self::EMAIL]);
        $bodies = implode("\n", $this->queuedMessageBodies());

        self::assertStringContainsString('SendPasswordResetLinkMessage', $bodies);
        self::assertStringNotContainsString('token', $bodies);
        self::assertStringNotContainsString('reset-password', $bodies);
        self::assertStringNotContainsString(self::EMAIL, $bodies);

        $this->processQueue();
        $token = $this->tokenFrom($this->lastEmail());

        self::assertSame(0, $this->queuedMessageCount(), 'The e-mail is sent by the worker itself, not queued again.');
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE body LIKE :token', ['token' => '%'.$token.'%']));
    }

    public function testResponseIsTheSameForAnyEmail(): void
    {
        $this->configureSite();
        $this->register();
        $this->register('blocked@example.com');
        $this->connection()->executeStatement("UPDATE users SET is_blocked = TRUE WHERE email = 'blocked@example.com'");

        $responses = [];
        $emails = [];

        foreach ([self::EMAIL, 'nobody@example.com', 'blocked@example.com', 'editor@example.com'] as $email) {
            $this->request('POST', self::REQUEST, ['email' => $email]);
            $responses[$email] = $this->comparableResponse();
            $this->processQueue();
            $emails[$email] = \count(self::getMailerMessages());
        }

        self::assertCount(1, array_unique($responses), (string) json_encode($responses));
        self::assertSame([self::EMAIL => 1, 'nobody@example.com' => 0, 'blocked@example.com' => 0, 'editor@example.com' => 0], $emails);
    }

    public function testUserBlockedAfterTheRequestGetsNoEmail(): void
    {
        $this->configureSite();
        $this->register();

        $this->request('POST', self::REQUEST, ['email' => self::EMAIL]);
        $this->connection()->executeStatement('UPDATE users SET is_blocked = TRUE');
        $this->processQueue();

        self::assertEmailCount(0);
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM user_password_reset_tokens'));
    }

    public function testWithoutSiteUrlNoEmailIsSentAndTheAnswerIsTheSame(): void
    {
        $this->register();

        $this->request('POST', self::REQUEST, ['email' => self::EMAIL]);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(['accepted' => true], $this->data());
        $this->processQueue();
        self::assertEmailCount(0);
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM user_password_reset_tokens'));
    }

    public function testInvalidEmailIsRejected(): void
    {
        $this->request('POST', self::REQUEST, ['email' => 'not-an-email']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['email'], $this->violationFields());
    }

    public function testResetChangesPasswordAndRevokesEverySession(): void
    {
        $this->configureSite();
        $this->register();
        $bearer = $this->login(self::PASSWORD);
        $this->request('POST', '/api/v1/auth/session', ['email' => self::EMAIL, 'password' => self::PASSWORD], headers: ['X-CSRF-Protection' => '1']);
        self::assertResponseStatusCodeSame(204);
        $token = $this->requestToken();

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => self::NEW_PASSWORD]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['password_changed' => true], $this->data());
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        $cookies = $this->client->getResponse()->headers->getCookies();
        self::assertCount(1, $cookies);
        self::assertSame('site_session', $cookies[0]->getName());
        self::assertTrue($cookies[0]->isCleared());

        $this->request('GET', '/api/v1/auth/me', token: $bearer);
        self::assertResponseStatusCodeSame(401);
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM user_access_tokens'), 'Cookie sessions are revoked too.');

        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_credentials', $this->errorCode());
        $this->login(self::NEW_PASSWORD);
    }

    public function testLinkWorksOnce(): void
    {
        $this->configureSite();
        $this->register();
        $token = $this->requestToken();

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(200);

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => 'another-password']);
        $this->assertInvalidToken();
        $this->login(self::NEW_PASSWORD);
    }

    public function testExpiredLinkIsInvalid(): void
    {
        $this->configureSite();
        $this->register();
        $token = $this->requestToken();

        $lifetime = $this->connection()->fetchOne('SELECT EXTRACT(EPOCH FROM expires_at - created_at)::int FROM user_password_reset_tokens');
        self::assertSame(3600, $lifetime, 'The link lives 60 minutes.');

        $this->connection()->executeStatement("UPDATE user_password_reset_tokens SET expires_at = NOW() - INTERVAL '1 second'");

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => self::NEW_PASSWORD]);
        $this->assertInvalidToken();
        $this->login(self::PASSWORD);
    }

    public function testOnlyTheLastLinkWorks(): void
    {
        $this->configureSite();
        $this->register();
        $first = $this->requestToken();
        $second = $this->requestToken();

        $this->request('POST', self::CONFIRM, ['token' => $first, 'password' => self::NEW_PASSWORD]);
        $this->assertInvalidToken();

        $this->request('POST', self::CONFIRM, ['token' => $second, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(200);
    }

    public function testRejectedPasswordDoesNotSpendTheLink(): void
    {
        $this->configureSite();
        $this->register();
        $token = $this->requestToken();

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => 'short']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['password'], $this->violationFields());
        $resetError = $this->client->getResponse()->getContent();

        $this->request('POST', '/api/v1/auth/register', ['email' => 'other@example.com', 'password' => 'short']);
        self::assertSame($resetError, $this->client->getResponse()->getContent(), 'The same password error as on registration.');

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(200);
    }

    /**
     * T-092: the same simple password rule as on registration; the link is not spent.
     */
    public function testSimplePasswordIsRejectedLikeOnRegistration(): void
    {
        $this->configureSite();
        $this->register();
        $token = $this->requestToken();

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => '12345678'], headers: ['Accept-Language' => 'en']);
        self::assertResponseStatusCodeSame(422);
        $resetError = $this->client->getResponse()->getContent();
        self::assertSame(
            ['error' => ['code' => 'validation_failed', 'message' => 'Request validation failed.', 'violations' => [[
                'field' => 'password',
                'message' => 'This password is too easy to guess. Avoid repeats, sequences (12345678, abcdefgh) and common passwords.',
                'code' => 'password_too_simple',
            ]]]],
            $this->json(),
        );

        $this->request('POST', '/api/v1/auth/register', ['email' => 'other@example.com', 'password' => '12345678'], headers: ['Accept-Language' => 'en']);
        self::assertSame($resetError, $this->client->getResponse()->getContent(), 'The same password error as on registration.');

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(200);
    }

    /**
     * T-092 and the decision of the lead in T-084: a reset proves access to the e-mail and clears the sign-in delay.
     */
    public function testResetClearsTheSignInDelayOfTheAccount(): void
    {
        $this->configureSite();
        $this->register();
        $token = $this->requestToken();

        for ($i = 1; $i <= 10; ++$i) {
            $this->signInFrom('198.51.100.'.$i, 'wrong-password');
            self::assertResponseStatusCodeSame(401);
        }

        $this->signInFrom('198.51.100.11', self::PASSWORD);
        self::assertResponseStatusCodeSame(429);

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(200);

        $this->signInFrom('198.51.100.12', self::NEW_PASSWORD);
        self::assertResponseIsSuccessful();
    }

    public function testMalformedAndUnknownTokens(): void
    {
        $this->request('POST', self::CONFIRM, ['token' => '', 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['token'], $this->violationFields());

        $this->request('POST', self::CONFIRM, ['token' => str_repeat('a', 257), 'password' => self::NEW_PASSWORD]);
        self::assertSame(['token'], $this->violationFields());

        $this->request('POST', self::CONFIRM, ['token' => str_repeat('a', 64), 'password' => self::NEW_PASSWORD]);
        $this->assertInvalidToken();
    }

    public function testConcurrentRequestWithTheSameTokenIsRejected(): void
    {
        $this->configureSite();
        $this->register();
        $token = $this->requestToken();

        // A second connection plays the first of two concurrent confirms: it has consumed the token but not committed yet.
        $params = $this->connection()->getParams();
        $host = $params['host'] ?? null;
        $port = $params['port'] ?? 5432;
        $user = $params['user'] ?? null;
        $password = $params['password'] ?? null;
        $database = $params['dbname'] ?? null;
        self::assertIsString($host);
        self::assertIsInt($port);
        self::assertIsString($user);
        self::assertIsString($password);
        self::assertIsString($database);
        $concurrent = DriverManager::getConnection(['driver' => 'pdo_pgsql', 'host' => $host, 'port' => $port, 'user' => $user, 'password' => $password, 'dbname' => $database]);
        $concurrent->beginTransaction();
        self::assertSame(1, $concurrent->executeStatement(
            'DELETE FROM user_password_reset_tokens WHERE id = (SELECT id FROM user_password_reset_tokens WHERE token_hash = :hash FOR UPDATE)',
            ['hash' => hash('sha256', $token)],
        ));

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => 'second-password']);
        $this->assertInvalidToken();

        $concurrent->rollBack();
        $concurrent->close();

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(200);
        $this->login(self::NEW_PASSWORD);
    }

    public function testBlockedUserCannotUseTheLink(): void
    {
        $this->configureSite();
        $this->register();
        $token = $this->requestToken();
        $this->connection()->executeStatement('UPDATE users SET is_blocked = TRUE');

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => self::NEW_PASSWORD]);

        $this->assertInvalidToken();
    }

    public function testPasswordChangeInProfileCancelsTheLink(): void
    {
        $this->configureSite();
        $this->register();
        $token = $this->requestToken();
        $bearer = $this->login(self::PASSWORD);

        $this->request('POST', '/api/v1/auth/password', ['current_password' => self::PASSWORD, 'new_password' => 'changed-password'], $bearer);
        self::assertResponseStatusCodeSame(204);

        $this->request('POST', self::CONFIRM, ['token' => $token, 'password' => self::NEW_PASSWORD]);
        $this->assertInvalidToken();
    }

    public function testRequestsAreLimitedPerIpIncludingInvalidOnes(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->postFrom('203.0.113.1', self::REQUEST, ['email' => 'not-an-email']);
            self::assertResponseStatusCodeSame(422);
        }

        for ($i = 1; $i <= 5; ++$i) {
            $this->postFrom('203.0.113.1', self::REQUEST, ['email' => 'user'.$i.'@example.com']);
            self::assertResponseStatusCodeSame(202);
        }

        $this->postFrom('203.0.113.1', self::REQUEST, ['email' => 'user9@example.com']);
        self::assertResponseStatusCodeSame(429);
        self::assertSame('too_many_requests', $this->errorCode());
        self::assertResponseHasHeader('Retry-After');

        $this->postFrom('203.0.113.2', self::REQUEST, ['email' => 'user9@example.com']);
        self::assertResponseStatusCodeSame(202, 'Another IP has its own counter.');
    }

    public function testRequestsAreLimitedPerEmailForAnyEmail(): void
    {
        $this->configureSite();
        $this->register();

        foreach ([self::EMAIL, 'nobody@example.com'] as $email) {
            foreach (['198.51.100.1', '198.51.100.2', '198.51.100.3'] as $ip) {
                $this->postFrom($ip, self::REQUEST, ['email' => ' '.strtoupper($email).' ']);
                self::assertResponseStatusCodeSame(202);
            }

            $this->postFrom('198.51.100.4', self::REQUEST, ['email' => $email]);
            self::assertResponseStatusCodeSame(429, $email);
            self::assertResponseHasHeader('Retry-After');
            self::assertSame(3, $this->queuedMessageCount(), 'Only the three accepted requests of the active user are queued.');
        }
    }

    public function testConfirmIsLimitedPerIp(): void
    {
        for ($i = 1; $i <= 10; ++$i) {
            $this->postFrom('203.0.113.5', self::CONFIRM, ['token' => str_repeat('b', 64), 'password' => self::NEW_PASSWORD]);
            self::assertResponseStatusCodeSame(422);
        }

        $this->postFrom('203.0.113.5', self::CONFIRM, ['token' => str_repeat('b', 64), 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
    }

    public function testScheduledCleanupRemovesExpiredResetTokens(): void
    {
        $this->configureSite();
        $this->register();
        $this->register('other@example.com');
        $this->requestToken();
        $this->request('POST', self::REQUEST, ['email' => 'other@example.com']);
        $this->processQueue();
        $this->connection()->executeStatement("UPDATE user_password_reset_tokens SET expires_at = NOW() - INTERVAL '1 second' WHERE id = 1");

        static::getContainer()->get(MessageBusInterface::class)->dispatch(new RemoveExpiredUserTokensMessage());

        self::assertSame([2], $this->connection()->fetchFirstColumn('SELECT id FROM user_password_reset_tokens'));
    }

    private function requestToken(): string
    {
        $this->request('POST', self::REQUEST, ['email' => self::EMAIL]);
        self::assertResponseStatusCodeSame(202);
        $this->processQueue();

        return $this->tokenFrom($this->lastEmail());
    }

    /**
     * Handles the queued messages here, as the worker would.
     */
    private function processQueue(): void
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        $bus = static::getContainer()->get(MessageBusInterface::class);
        // The worker clears the entity manager between messages, so it sees changes made after the request.
        static::getContainer()->get('doctrine.orm.entity_manager')->clear();

        do {
            $envelopes = [...$transport->get()];

            foreach ($envelopes as $envelope) {
                $bus->dispatch($envelope->with(new ReceivedStamp('async')));
                $transport->ack($envelope);
            }
        } while ([] !== $envelopes);
    }

    private function queuedMessageCount(): int
    {
        return \count($this->queuedMessageBodies());
    }

    /**
     * @return list<string>
     */
    private function queuedMessageBodies(): array
    {
        $bodies = [];

        foreach ($this->connection()->fetchFirstColumn("SELECT body FROM messenger_messages WHERE queue_name = 'default'") as $body) {
            self::assertIsString($body);
            $bodies[] = $body;
        }

        return $bodies;
    }

    /**
     * Each address behind the trusted proxy has its own per-IP limit.
     */
    private function signInFrom(string $clientIp, string $password): void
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

    private function tokenFrom(Email $email): string
    {
        self::assertSame(1, preg_match('~#token=([0-9a-f]{64})$~m', (string) $email->getTextBody(), $match));

        return $match[1];
    }

    private function lastEmail(): Email
    {
        $messages = self::getMailerMessages();
        $email = end($messages);
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }

    private function assertInvalidToken(): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_reset_token', $this->errorCode());
        $error = $this->json()['error'];
        self::assertIsArray($error);
        self::assertArrayNotHasKey('violations', $error);
    }

    private function comparableResponse(): string
    {
        $response = $this->client->getResponse();
        $headers = $response->headers->all();
        unset($headers['date']);

        return $response->getStatusCode().' '.$response->getContent().' '.json_encode($headers);
    }

    private function register(string $email = self::EMAIL): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
    }

    private function login(string $password): string
    {
        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => $password]);
        self::assertResponseIsSuccessful();

        return $this->stringAt($this->data(), 'access_token');
    }

    /**
     * @param array<string, string> $body
     */
    private function postFrom(string $ip, string $uri, array $body): void
    {
        $this->client->request('POST', $uri, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => $ip,
        ], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    private function configureSite(): void
    {
        $this->request('PUT', '/api/v1/admin/settings', [
            'site_name' => ['ru' => 'Топ серверов', 'en' => 'Server Top'],
            'site_url' => 'https://example.com',
        ], $this->administrator);
        self::assertResponseIsSuccessful();
    }
}
