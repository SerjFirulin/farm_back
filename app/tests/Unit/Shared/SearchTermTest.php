<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Presentation\Http\Request\SearchTerm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SearchTermTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function terms(): iterable
    {
        yield 'null' => [null, null];
        yield 'plain' => ['demo', 'demo'];
        yield 'leading space' => [' demo', 'demo'];
        yield 'trailing space' => ['demo ', 'demo'];
        yield 'both sides' => ["\t demo \n", 'demo'];
        yield 'inner space kept' => [' my  server ', 'my  server'];
        yield 'non-breaking space' => ["\u{00A0}demo\u{00A0}", 'demo'];
        yield 'only spaces' => ['   ', null];
        yield 'empty' => ['', null];
        yield 'cyrillic' => [' сервер ', 'сервер'];
    }

    #[DataProvider('terms')]
    public function testNormalize(?string $input, ?string $expected): void
    {
        self::assertSame($expected, SearchTerm::normalize($input));
    }

    public function testInvalidUtf8IsLeftUntouched(): void
    {
        self::assertSame(" \xFF ", SearchTerm::normalize(" \xFF "));
    }
}
