<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Import;

use App\Catalog\Application\Import\L2oops\L2oopsCatalogValues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class L2oopsCatalogValuesTest extends TestCase
{
    #[DataProvider('slugs')]
    public function testSlug(string $label, ?string $expected): void
    {
        self::assertSame($expected, L2oopsCatalogValues::slug($label));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function slugs(): iterable
    {
        yield 'two words' => ['High Five', 'high-five'];
        yield 'plus' => ['Interlude+', 'interlude-plus'];
        yield 'rate' => ['x1200', 'x1200'];
        yield 'upper' => ['GVE', 'gve'];
        yield 'garbage' => ['+++', 'plus-plus-plus'];
        yield 'empty' => ['  ', null];
        yield 'cyrillic only' => ['Хроника', null];
    }

    #[DataProvider('sites')]
    public function testNormalizeSite(string $url, ?string $expected): void
    {
        self::assertSame($expected, L2oopsCatalogValues::normalizeSite($url));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function sites(): iterable
    {
        yield 'plain' => ['https://scryde.game', 'scryde.game'];
        yield 'case, www, slash' => ['HTTP://www.Scryde.Game/', 'scryde.game'];
        yield 'tracking' => ['https://scryde.game/?utm_source=l2oops#top', 'scryde.game'];
        yield 'path kept' => ['https://example.com/l2/', 'example.com/l2'];
        yield 'no scheme' => ['scryde.game', 'scryde.game'];
        yield 'empty' => ['', null];
        yield 'no host' => ['https://', null];
    }

    public function testStoredSlugs(): void
    {
        self::assertSame(['high-five'], L2oopsCatalogValues::storedSlugs('high-five'));
        self::assertSame(['x5', 'x7'], L2oopsCatalogValues::storedSlugs(['x5', 'x7']));
        self::assertSame(['x5', 'x5'], L2oopsCatalogValues::storedSlugs(['ru' => 'x5', 'en' => 'x5']));
        self::assertSame([], L2oopsCatalogValues::storedSlugs(null));
    }
}
