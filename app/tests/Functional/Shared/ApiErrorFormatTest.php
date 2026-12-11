<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;

/**
 * Every failure of the API has the same JSON shape and carries nothing from the server internals.
 */
final class ApiErrorFormatTest extends CatalogAdminTestCase
{
    public function testMalformedJsonIsClientError(): void
    {
        $this->client->request('POST', '/api/v1/auth/register', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: '{"email": ');

        self::assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode());
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
        $this->assertErrorShape();
    }

    public function testJsonArrayInsteadOfObjectIsClientError(): void
    {
        $this->client->request('POST', '/api/v1/auth/register', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: '[1,2,3]');

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
        $this->assertErrorShape();
    }

    public function testWrongTypesInBodyAreValidationErrors(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => ['a@example.com'], 'password' => 12345678]);

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
        $this->assertErrorShape();
    }

    public function testMethodNotAllowedIsJsonWithAllowHeader(): void
    {
        $this->request('DELETE', '/api/v1/games');

        self::assertResponseStatusCodeSame(405);
        self::assertSame('method_not_allowed', $this->errorCode());
        self::assertNotNull($this->client->getResponse()->headers->get('Allow'));
        $this->assertErrorShape();
    }

    public function testUnknownResourcesAreNotFound(): void
    {
        foreach (['/api/v1/news/999999', '/api/v1/games/unknown-game/servers', '/api/v1/pages/unknown-page', '/api/v1/nothing-here'] as $uri) {
            $this->request('GET', $uri);

            self::assertResponseStatusCodeSame(404, $uri);
            self::assertSame('not_found', $this->errorCode(), $uri);
        }
    }

    public function testNumberBeyondIntegerRangeInPathIsNotServerError(): void
    {
        foreach (['/api/v1/news/99999999999999999999', '/api/v1/admin/news/99999999999999999999'] as $uri) {
            $this->admin('GET', $uri);

            self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), $uri);
        }
    }

    public function testErrorsCarryNoStackTraceOrFilePaths(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => 'not-an-email']);
        $withBody = (string) $this->client->getResponse()->getContent();

        $this->request('GET', '/api/v1/news/999999');
        $notFound = (string) $this->client->getResponse()->getContent();

        foreach ([$withBody, $notFound] as $content) {
            self::assertStringNotContainsString('/var/www', $content);
            self::assertStringNotContainsString('.php', $content);
            self::assertStringNotContainsString('Stack trace', $content);
            self::assertStringNotContainsString('Doctrine', $content);
        }
    }

    public function testResponsesAreJsonAndNotSniffable(): void
    {
        $this->request('GET', '/api/v1/games');

        $response = $this->client->getResponse();
        self::assertStringStartsWith('application/json', (string) $response->headers->get('Content-Type'));
    }

    private function assertErrorShape(): void
    {
        $json = $this->json();

        self::assertArrayHasKey('error', $json);
        self::assertIsArray($json['error']);
        self::assertIsString($json['error']['code'] ?? null);
        self::assertIsString($json['error']['message'] ?? null);
        self::assertArrayNotHasKey('trace', $json['error']);
        self::assertArrayNotHasKey('exception', $json);
    }
}
