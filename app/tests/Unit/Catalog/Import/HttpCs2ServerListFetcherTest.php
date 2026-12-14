<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Import;

use App\Catalog\Application\Import\MonitoringCs2\Cs2SourceException;
use App\Catalog\Infrastructure\Import\HttpCs2ServerListFetcher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class HttpCs2ServerListFetcherTest extends TestCase
{
    public function testOneRequestToTheFixedApiAddress(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['max_redirects'] ?? null];

            return new MockResponse('[]', ['response_headers' => ['content-type' => 'application/json; charset=utf-8']]);
        });

        self::assertSame('[]', (new HttpCs2ServerListFetcher($client))->fetch(100));
        self::assertSame([['GET', 'https://monitoringcs2.com/api/servers?limit=100&offset=0', 0]], $requests);
    }

    public function testRejectsErrorsRedirectsWrongTypeAndLargeBodies(): void
    {
        $answers = [
            'HTTP 503' => new MockResponse('', ['http_code' => 503]),
            'HTTP 301' => new MockResponse('', ['http_code' => 301, 'response_headers' => ['location' => 'https://example.com/']]),
            'not JSON' => new MockResponse('<html>', ['response_headers' => ['content-type' => 'text/html']]),
            'larger' => new MockResponse(str_repeat(' ', 2_000_001), ['response_headers' => ['content-type' => 'application/json']]),
        ];

        foreach ($answers as $case => $answer) {
            try {
                (new HttpCs2ServerListFetcher(new MockHttpClient($answer)))->fetch(10);
                self::fail($case.': no exception.');
            } catch (Cs2SourceException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
