<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Infrastructure\Html\RichTextParser;
use App\Shared\Infrastructure\Html\RichTextParsingCost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RichTextParsingCostTest extends TestCase
{
    #[DataProvider('expensiveTexts')]
    public function testEstimateIsNotLowerThanMemoryOfParsing(string $html): void
    {
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $tree = new RichTextParser()->parse($html);
        $used = memory_get_peak_usage() - $before;
        unset($tree);

        self::assertGreaterThan(1024 * 1024, $used, 'The parser recreates many elements.');
        self::assertTrue(RichTextParsingCost::exceeds($html, $used));
    }

    /**
     * Variations of T-031 that take from 1 to 40 MB.
     *
     * @return iterable<string, array{string}>
     */
    public static function expensiveTexts(): iterable
    {
        yield 'tags with different attributes in paragraphs' => [self::numbered('<p><b title=%d>x', 200)];
        yield 'every formatting tag' => [self::numbered('<p><a href=%1$d><b title=%1$d><big title=%1$d><code title=%1$d><em title=%1$d><font color=%1$d><i title=%1$d><nobr title=%1$d><s title=%1$d><small title=%1$d><strike title=%1$d><strong title=%1$d><tt title=%1$d><u title=%1$d>x', 30)];
        yield 'open tags before paragraphs' => ['<p>'.self::numbered('<i title=%d>', 10).'x'.str_repeat('<p>x', 2000)];
        yield 'long attribute' => ['<p><b title="'.str_repeat('a', 5000).'">x'.str_repeat('<p>x', 1000)];
        yield 'many attributes' => ['<p><b '.self::numbered('a%d ', 200).'>x'.str_repeat('<p>x', 300)];
        yield 'quotes in unquoted values' => [self::numbered('<p><u title=a"%d\'>x', 200)];
        yield 'list items' => [self::numbered('<li><em title=%d>x', 200)];
        yield 'headings' => [self::numbered('<h2><font size=%d>x</h2>', 200)];
        yield 'divisions' => [self::numbered('<div><s title=%d>x</div>', 200)];
        yield 'closed parent elements' => [self::numbered('<span><strong title=%d>x</span>', 200)];
        yield 'nobr' => [self::numbered('<p><nobr title=%d>x', 200)];
        yield 'table cells' => ['<table><tr><td>'.self::numbered('<p><b title=%d>x', 200).'</td></tr></table>'];
        yield 'foster parenting' => ['<table>'.self::numbered('<p><b title=%d>x', 200)];
        yield 'adoption agency with eight blocks' => [self::numbered('<b title=%d>', 200).str_repeat('<div>', 8).str_repeat('</b>', 400).str_repeat('<p>x', 50)];
        yield 'misnested end tags' => [self::numbered('<p><b title=%1$d><i title=%1$d>x</b>', 200)];
        yield 'links in blocks' => [self::numbered('<a href=%d>'.str_repeat('<div>', 8).'x', 100).str_repeat('<p>x', 200)];
        yield 'after a script' => ['<script>if (a < b) {}</script>'.self::numbered('<p><b title=%d>x', 200)];
        yield 'after SVG' => ['<svg><style><b>'.self::numbered('<p><b title=%d>x', 200)];
        yield 'after a comment in a script' => ['<script><!--<script></script>--></script>'.self::numbered('<p><b title=%d>x', 200)];
        yield 'raw text element ignored in a select' => ['<select><style></select>'.self::numbered('<p><b title=%d>x', 200)];
        yield 'null characters and line breaks' => [self::numbered("<p\r\n><b title=%d\0\r>x", 200)];
    }

    /**
     * The parser does not read these tags as tags or removes the elements soon, and the estimate sees that.
     */
    #[DataProvider('cheapTexts')]
    public function testTagsThatTheParserDoesNotKeepOpenAreCheap(string $html): void
    {
        // The limit of the sanitizer.
        self::assertFalse(RichTextParsingCost::exceeds($html, 8 * 1024 * 1024));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function cheapTexts(): iterable
    {
        yield 'closed tags' => [self::numbered('<p><b title=%1$d>x</b> <i title=%1$d>y</i> <a href="/%1$d">z</a></p>', 2000)];
        yield 'tags in a comment' => ['<!-- '.self::numbered('<p><b title=%d>x', 2000).' -->'.str_repeat('<p>x', 2000)];
        yield 'tags in an attribute' => ['<p title="'.self::numbered('<p><b title=%d>x', 2000).'">'.str_repeat('<p>x', 2000)];
        yield 'tags in a text area' => ['<textarea>'.self::numbered('<p><b title=%d>x', 2000).'</textarea>'.str_repeat('<p>x', 2000)];
        yield 'unclosed links' => [self::numbered('<p><a href="https://example.com/%d">x', 500)];
        yield 'text ends inside a tag' => [str_repeat('<p>x', 2000).'<b title="'.self::numbered('<p><b title=%d>x', 2000)];
    }

    public function testLongAttributesRepeatedInParagraphsAreExpensive(): void
    {
        // Each element created again repeats the attribute, and the sanitizer writes "&#64;" for each "@".
        self::assertTrue(RichTextParsingCost::exceeds('<p><b title="'.str_repeat('@', 60000).'">x'.str_repeat('<p>x', 46), 8 * 1024 * 1024));
    }

    /**
     * Texts of 100000 characters with no end of a comment of one kind.
     */
    #[DataProvider('comments')]
    public function testManyCommentsAreEstimatedInLinearTime(string $html): void
    {
        $start = hrtime(true);
        self::assertFalse(RichTextParsingCost::exceeds($html, 8 * 1024 * 1024));
        self::assertLessThan(200_000_000, hrtime(true) - $start, 'Took more than 0.2 s.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function comments(): iterable
    {
        yield 'empty comments' => ['<p>'.str_repeat('<!---->', 14285)];
        yield 'ended by "-->"' => ['<p>'.str_repeat('<!--a-->', 12499)];
        yield 'ended by "--!>"' => ['<p><b>'.str_repeat('<!--a--!>', 11110)];
    }

    private static function numbered(string $format, int $count): string
    {
        return implode('', array_map(static fn (int $number): string => \sprintf($format, $number), range(1, $count)));
    }
}
