<?php

declare(strict_types=1);

namespace App\Tests\Unit\Seo;

use App\Seo\Application\Public\SeoText;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

final class SeoTextTest extends TestCase
{
    public function testLineCollapsesAnyWhitespaceIntoOneSpace(): void
    {
        self::assertSame('a b c', SeoText::line("  a \n\t b\u{00A0}\u{00A0}c \r\n"));
        self::assertSame('', SeoText::line(" \n "));
        self::assertSame('Привет мир', SeoText::line("Привет\u{2003}мир"));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bodies(): iterable
    {
        yield 'plain text' => ["First\nsecond  line", 'First second line'];
        yield 'less-than sign is not a tag' => ['1 < 2 and 3 > 2', '1 < 2 and 3 > 2'];
        yield 'unclosed bracket is not a tag' => ['a <b', 'a <b'];
        yield 'paragraphs' => ['<p>One</p><p>Two</p>', 'One Two'];
        yield 'inline tags do not glue words' => ['<p>Hello <b>big</b> world</p>', 'Hello big world'];
        yield 'space before full stop is removed' => ['<p>Hello <b>world</b>.</p>', 'Hello world.'];
        yield 'entities are decoded' => ['<p>Tom &amp; Jerry&nbsp;&quot;show&quot;</p>', 'Tom & Jerry "show"'];
        yield 'script is dropped with content' => ['<p>a</p><script>alert(1)</script><p>b</p>', 'a b'];
        yield 'style is dropped with content' => ['<style>p{color:red}</style><p>a</p>', 'a'];
        yield 'unclosed script is dropped to the end' => ['<p>a</p><script>alert(1)', 'a'];
        yield 'comment is dropped' => ['<p>a<!-- hidden -->b</p>', 'a b'];
        yield 'heading becomes a sentence' => ['<h1>Title</h1><p>Hello world.</p>', 'Title. Hello world.'];
        yield 'heading with a mark keeps it' => ['<h2>Why?</h2><p>Because.</p>', 'Why? Because.'];
        yield 'list items become sentences' => ['<ul><li>One</li><li>Two</li></ul>', 'One. Two.'];
        yield 'attributes with angle brackets' => ['<a title="a > b" href="/x">link</a>', 'link'];
        yield 'empty html' => ['<p> </p>', ''];
    }

    public function testFromBody(): void
    {
        foreach (self::bodies() as $case => $arguments) {
            try {
                $this->checkFromBody(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkFromBody(string $body, string $expected): void
    {
        self::assertSame($expected, SeoText::fromBody($body));
    }

    public function testShortTextIsNotTruncated(): void
    {
        self::assertSame('short', SeoText::truncate('short', 10));
        self::assertSame('exactly ten', SeoText::truncate('exactly ten', 11));
    }

    public function testTruncateCutsAtWordBoundaryAndCountsEnding(): void
    {
        $result = SeoText::truncate('aaaa bbbb cccc dddd', 15);

        self::assertSame('aaaa bbbb cccc…', $result);
        self::assertLessThanOrEqual(15, mb_strlen($result));
    }

    public function testTruncateBacksOffToPreviousWordWhenItCutsAWord(): void
    {
        self::assertSame('aaaa bbbb…', SeoText::truncate('aaaa bbbb cccccccc', 16));
    }

    public function testTruncateKeepsCutInsideWordIfBoundaryWouldDropMoreThanHalf(): void
    {
        self::assertSame('hello wonderfu…', SeoText::truncate('hello wonderful world', 15));
    }

    public function testTruncateRemovesTrailingPunctuationBeforeEnding(): void
    {
        self::assertSame('Hello, world…', SeoText::truncate('Hello, world, and more text here', 14));
    }

    public function testTruncateAcceptsOwnEndingAndCountsCharactersNotBytes(): void
    {
        self::assertSame('abc...', SeoText::truncate('abcdefghij', 6, '...'));
        self::assertSame('Привет…', SeoText::truncate('Приветствую всех', 7));
    }

    public function testSentenceAddsFullStopOnlyWhenNeeded(): void
    {
        self::assertSame('Hello.', SeoText::sentence('Hello'));
        self::assertSame('Hello.', SeoText::sentence('Hello.'));
        self::assertSame('Hello!', SeoText::sentence('Hello!'));
        self::assertSame('Hello?', SeoText::sentence('Hello?'));
        self::assertSame('Hello…', SeoText::sentence('Hello…'));
    }
}
