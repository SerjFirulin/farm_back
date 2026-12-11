<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared;

use App\Tests\Functional\ApiTestCase;

/**
 * T-035: the client address comes from X-Forwarded-For only when the connection is opened by a trusted proxy
 * (framework.trusted_proxies, in the test environment 10.0.0.10).
 */
final class ClientIpRateLimitTest extends ApiTestCase
{
    private const string PROXY = '10.0.0.10';
    private const string STRANGER = '203.0.113.50';

    public function testClientAddressIsTakenFromForwardedForOfTrustedProxy(): void
    {
        $this->client->request('GET', '/api/v1/auth/session', server: ['REMOTE_ADDR' => self::PROXY, 'HTTP_X_FORWARDED_FOR' => '198.51.100.7']);

        self::assertSame('198.51.100.7', $this->client->getRequest()->getClientIp());
    }

    public function testForwardedForOfUntrustedClientIsIgnored(): void
    {
        $this->client->request('GET', '/api/v1/auth/session', server: ['REMOTE_ADDR' => self::STRANGER, 'HTTP_X_FORWARDED_FOR' => '198.51.100.7']);

        self::assertSame(self::STRANGER, $this->client->getRequest()->getClientIp());
    }

    public function testProtoAndHostHeadersAreNotTrusted(): void
    {
        $this->client->request('GET', '/api/v1/auth/session', server: [
            'REMOTE_ADDR' => self::PROXY,
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'evil.example',
        ]);

        self::assertFalse($this->client->getRequest()->isSecure());
        self::assertNotSame('evil.example', $this->client->getRequest()->getHost());
    }

    public function testSignInLimitIsCountedPerRealClientBehindProxy(): void
    {
        $this->exhaust('198.51.100.1', fn (string $ip) => $this->signInBehindProxy($ip, '/api/v1/auth/login'));

        $this->signInBehindProxy('198.51.100.1', '/api/v1/auth/session');
        self::assertResponseStatusCodeSame(429, 'The counter is shared by both sign-in endpoints.');

        $this->signInBehindProxy('198.51.100.2', '/api/v1/auth/login');
        self::assertResponseStatusCodeSame(401, 'Another visitor is not affected.');
    }

    public function testAdminSignInLimitIsCountedPerRealClientBehindProxy(): void
    {
        $this->exhaust('198.51.100.1', fn (string $ip) => $this->signInBehindProxy($ip, '/api/v1/admin/auth/login'));

        $this->signInBehindProxy('198.51.100.2', '/api/v1/admin/auth/login');
        self::assertResponseStatusCodeSame(401);
    }

    public function testRegistrationLimitIsCountedPerRealClientBehindProxy(): void
    {
        for ($i = 1; $i <= 10; ++$i) {
            $this->register('198.51.100.1', 'user'.$i.'@example.com');
            self::assertResponseStatusCodeSame(201);
        }

        $this->register('198.51.100.1', 'user11@example.com');
        self::assertResponseStatusCodeSame(429);

        $this->register('198.51.100.2', 'other@example.com');
        self::assertResponseStatusCodeSame(201);
    }

    public function testFeedbackLimitIsCountedPerRealClientBehindProxy(): void
    {
        $this->exhaust('198.51.100.1', fn (string $ip) => $this->feedback($ip), 202);

        $this->feedback('198.51.100.2');
        self::assertResponseStatusCodeSame(202);
    }

    public function testLikeLimitIsCountedPerRealClientBehindProxy(): void
    {
        $token = $this->userToken();

        for ($i = 1; $i <= 30; ++$i) {
            $this->like('198.51.100.1', $token);
            self::assertResponseStatusCodeSame(404);
        }

        $this->like('198.51.100.1', $token);
        self::assertResponseStatusCodeSame(429);

        $this->like('198.51.100.2', $token);
        self::assertResponseStatusCodeSame(404);
    }

    public function testForgedForwardedForDoesNotBypassLimit(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->signInDirect(self::STRANGER, '198.51.100.'.$i);
            self::assertResponseStatusCodeSame(401);
        }

        $this->signInDirect(self::STRANGER, '198.51.100.99');
        self::assertResponseStatusCodeSame(429);
    }

    public function testRequestWithoutHeaderIsCountedByConnectionAddress(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->signInDirect(self::STRANGER);
            self::assertResponseStatusCodeSame(401);
        }

        $this->signInDirect(self::STRANGER);
        self::assertResponseStatusCodeSame(429);

        $this->signInDirect('203.0.113.51');
        self::assertResponseStatusCodeSame(401);
    }

    public function testProxyWithoutHeaderIsCountedByItsOwnAddress(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->signInDirect(self::PROXY);
            self::assertResponseStatusCodeSame(401);
        }

        $this->signInDirect(self::PROXY);
        self::assertResponseStatusCodeSame(429);
    }

    /**
     * @param callable(string): void $send
     */
    private function exhaust(string $client, callable $send, int $expected = 401): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $send($client);
            self::assertResponseStatusCodeSame($expected);
        }

        $send($client);
        self::assertResponseStatusCodeSame(429);
    }

    private function signInBehindProxy(string $client, string $path): void
    {
        $this->client->request('POST', $path, server: $this->server(self::PROXY, $client), content: $this->credentials());
    }

    private function signInDirect(string $connection, ?string $forwarded = null): void
    {
        $this->client->request('POST', '/api/v1/auth/login', server: $this->server($connection, $forwarded), content: $this->credentials());
    }

    private function register(string $forwarded, string $email): void
    {
        $this->client->request('POST', '/api/v1/auth/register', server: $this->server(self::PROXY, $forwarded), content: json_encode(['email' => $email, 'password' => 'Str0ng-Passw0rd!'], \JSON_THROW_ON_ERROR));
    }

    private function feedback(string $forwarded): void
    {
        $this->client->request('POST', '/api/v1/feedback', server: $this->server(self::PROXY, $forwarded), content: json_encode(['email' => 'player@example.com', 'subject' => 'S', 'message' => 'M'], \JSON_THROW_ON_ERROR));
    }

    private function like(string $forwarded, string $token): void
    {
        $this->client->request('POST', '/api/v1/servers/999/like', server: $this->server(self::PROXY, $forwarded) + ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
    }

    private function userToken(): string
    {
        $this->register('192.0.2.1', 'liker@example.com');
        self::assertResponseStatusCodeSame(201);

        $this->client->request('POST', '/api/v1/auth/login', server: $this->server(self::PROXY, '192.0.2.1'), content: json_encode(['email' => 'liker@example.com', 'password' => 'Str0ng-Passw0rd!'], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        $data = $this->json()['data'] ?? null;
        self::assertIsArray($data);
        self::assertIsString($data['access_token'] ?? null);

        return $data['access_token'];
    }

    private function credentials(): string
    {
        return json_encode(['email' => 'nobody@example.com', 'password' => 'wrong-password'], \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, string>
     */
    private function server(string $connection, ?string $forwarded): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_PROTECTION' => '1', 'REMOTE_ADDR' => $connection];

        if (null !== $forwarded) {
            $server['HTTP_X_FORWARDED_FOR'] = $forwarded;
        }

        return $server;
    }
}
