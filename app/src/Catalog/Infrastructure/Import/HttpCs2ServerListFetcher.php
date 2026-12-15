<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Import;

use App\Catalog\Application\Import\MonitoringCs2\Cs2ServerListFetcher;
use App\Catalog\Application\Import\MonitoringCs2\Cs2SourceException;
use App\Catalog\Application\Import\MonitoringCs2\Cs2SourceFailure;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * One GET request to the public API of monitoringcs2.com, the only allowed way to read its data (terms, п. 4; API limit
 * about one request per second per endpoint). The address is fixed here, only the number "limit" goes into the query.
 * Pages of the site are never requested. No redirects, bounded time and size.
 */
final readonly class HttpCs2ServerListFetcher implements Cs2ServerListFetcher
{
    private const string URL = 'https://monitoringcs2.com/api/servers';
    private const int MAX_BYTES = 2_000_000;

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    public function fetch(int $limit): string
    {
        try {
            $response = $this->httpClient->request('GET', self::URL, [
                'query' => ['limit' => $limit, 'offset' => 0],
                'headers' => [
                    'User-Agent' => 'ServersCatalogImport/1.0 (catalog import, at most 4 requests a day)',
                    'Accept' => 'application/json',
                ],
                'max_redirects' => 0,
                'timeout' => 10,
                'max_duration' => 30,
            ]);

            if (200 !== $response->getStatusCode()) {
                throw new Cs2SourceException(\sprintf('monitoringcs2.com answered with HTTP %d.', $response->getStatusCode()), Cs2SourceFailure::HttpError);
            }

            $type = $response->getHeaders()['content-type'][0] ?? '';
            if (!str_starts_with(strtolower($type), 'application/json')) {
                throw new Cs2SourceException('monitoringcs2.com answered with a body that is not JSON.', Cs2SourceFailure::InvalidResponse);
            }

            $body = '';
            foreach ($this->httpClient->stream($response) as $chunk) {
                $body .= $chunk->getContent();
                if (\strlen($body) > self::MAX_BYTES) {
                    $response->cancel();

                    throw new Cs2SourceException('The monitoringcs2.com answer is larger than the allowed size.', Cs2SourceFailure::TooLarge);
                }
            }

            return $body;
        } catch (ExceptionInterface $e) {
            throw new Cs2SourceException('monitoringcs2.com request failed: '.$e->getMessage(), Cs2SourceFailure::Unavailable, $e);
        }
    }
}
