<?php

declare(strict_types=1);

namespace App\Tests\Unit\News;

use App\News\Application\Source\SourceUrlKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SourceUrlKeyTest extends TestCase
{
    #[DataProvider('links')]
    public function testKey(string $url, string $key): void
    {
        self::assertSame($key, SourceUrlKey::of($url));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function links(): iterable
    {
        yield 'as is' => ['https://store.steampowered.com/news/app/2694490/view/123', 'https://store.steampowered.com/news/app/2694490/view/123'];
        yield 'scheme and host are lowercased' => ['HTTPS://Store.SteamPowered.com/News/App', 'https://store.steampowered.com/News/App'];
        yield 'fragment is dropped' => ['https://example.com/a#comments', 'https://example.com/a'];
        yield 'trailing slash is dropped' => ['https://example.com/a/', 'https://example.com/a'];
        yield 'root path' => ['https://example.com/', 'https://example.com'];
        yield 'slash before the query' => ['https://example.com/a/?l=english#top', 'https://example.com/a?l=english'];
        yield 'query is kept as is' => ['https://example.com/a?L=English&b=1', 'https://example.com/a?L=English&b=1'];
        yield 'port is kept' => ['http://Example.com:8080/x/', 'http://example.com:8080/x'];
        yield 'scheme stays: http and https are different links' => ['http://example.com/a', 'http://example.com/a'];
        yield 'telegram post' => ['https://t.me/s/Lineage2Russia/1234', 'https://t.me/s/Lineage2Russia/1234'];
    }
}
