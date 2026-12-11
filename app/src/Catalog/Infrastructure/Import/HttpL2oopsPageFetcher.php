<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Import;

use App\Catalog\Application\Import\L2oops\L2oopsPageFetcher;
use App\Catalog\Application\Import\L2oops\L2oopsSourceException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * One GET request to the fixed address of the l2oops.com main page. robots.txt of the site allows it;
 * pages with a query string, /server/ and the redirects "/out" are disallowed there and are never requested.
 * No redirects, bounded time and size, no attempt to bypass any protection of the site.
 */
final readonly class HttpL2oopsPageFetcher implements L2oopsPageFetcher
{
    private const string URL = 'https://l2oops.com/';
    private const int MAX_BYTES = 3_000_000;

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    public function fetchMainPage(): string
    {
        try {
            $response = $this->httpClient->request('GET', self::URL, [
                'headers' => [
                    'User-Agent' => 'ServersCatalogImport/1.0 (one-time catalog import)',
                    'Accept' => 'text/html',
                ],
                'max_redirects' => 0,
                'timeout' => 10,
                'max_duration' => 30,
            ]);

            if (200 !== $response->getStatusCode()) {
                throw new L2oopsSourceException(\sprintf('l2oops.com answered with HTTP %d.', $response->getStatusCode()));
            }

            $body = '';
            foreach ($this->httpClient->stream($response) as $chunk) {
                $body .= $chunk->getContent();
                if (\strlen($body) > self::MAX_BYTES) {
                    $response->cancel();

                    throw new L2oopsSourceException('The l2oops.com response is larger than the allowed size.');
                }
            }

            return $body;
        } catch (ExceptionInterface $e) {
            throw new L2oopsSourceException('l2oops.com request failed: '.$e->getMessage(), 0, $e);
        }
    }
}
