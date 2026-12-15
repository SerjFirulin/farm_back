<?php

declare(strict_types=1);

namespace App\ContentCollection\Infrastructure\Feed;

use App\ContentCollection\Application\Feed\FeedFetcher;
use App\ContentCollection\Application\Feed\FeedSourceException;
use App\ContentCollection\Domain\Model\SectionReason;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * GET of a feed with the limits of T-165 (10 s for the connection, the whole request bounded by the caller),
 * no redirects and at most 2 MB of the body.
 */
final readonly class HttpFeedFetcher implements FeedFetcher
{
    private const int MAX_BYTES = 2_000_000;
    private const int CONNECT_TIMEOUT = 10;

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    public function fetch(string $url, float $timeoutSeconds): string
    {
        $host = (string) parse_url($url, \PHP_URL_HOST);

        try {
            $response = $this->httpClient->request('GET', $url, [
                'headers' => [
                    'User-Agent' => 'ServersCatalogContent/1.0 (news of the catalog, at most 4 requests a day)',
                    'Accept' => 'application/rss+xml, application/xml, text/xml, text/html',
                ],
                'max_redirects' => 0,
                'timeout' => min(self::CONNECT_TIMEOUT, $timeoutSeconds),
                'max_duration' => $timeoutSeconds,
            ]);

            if (200 !== $response->getStatusCode()) {
                throw new FeedSourceException(\sprintf('%s answered with HTTP %d.', $host, $response->getStatusCode()), SectionReason::sourceHttpError());
            }

            $body = '';
            foreach ($this->httpClient->stream($response) as $chunk) {
                $body .= $chunk->getContent();

                if (\strlen($body) > self::MAX_BYTES) {
                    $response->cancel();

                    throw new FeedSourceException(\sprintf('The answer of %s is larger than the allowed size.', $host), SectionReason::sourceTooLarge());
                }
            }

            return $body;
        } catch (ExceptionInterface $exception) {
            throw new FeedSourceException(\sprintf('%s request failed: %s', $host, $exception->getMessage()), SectionReason::sourceUnavailable(), $exception);
        }
    }
}
