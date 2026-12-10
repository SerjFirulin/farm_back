<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Infrastructure\Html\RichTextParsingCost;
use App\Shared\Infrastructure\Html\SymfonyRichTextSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SymfonyRichTextSanitizerTest extends TestCase
{
    #[DataProvider('plainTexts')]
    public function testTextShownAsPlainIsUnchanged(string $text): void
    {
        self::assertSame($text, $this->sanitize($text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function plainTexts(): iterable
    {
        yield 'empty' => [''];
        yield 'special characters and line breaks' => [" R&D \"x\" 'y' &amp; &lt;b&gt;\r\n\n1 < 2 > 0 "];
        yield 'bracket before the letter only' => ['> 1 <b'];
        yield 'not a Latin letter' => ['<ж> </p> <!-- x --> <1> < b>'];
        yield 'unclosed tag' => ['<img src=x onerror=void(0) '];
        yield 'letter equal to "k" only in Unicode' => ["<\u{212A}>"];
        yield 'null character after the bracket' => ["<\0b>"];
        yield 'invalid UTF-8 after the bracket' => ["<\xFFb>"];
        yield 'long text' => [str_repeat('я <', 100000)];
    }

    #[DataProvider('markup')]
    public function testOrdinaryMarkupIsKept(string $html): void
    {
        self::assertSame($html, $this->sanitize($html));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function markup(): iterable
    {
        yield 'paragraph' => ["<p>Демо-страница <strong>о проекте</strong>,\n<em>курсив</em> &amp; <u>черта</u>.</p>"];
        yield 'headings' => ['<h1>1</h1><h2>2</h2><h3>3</h3><h4>4</h4><h5>5</h5><h6>6</h6>'];
        yield 'lists' => ['<ul><li>a</li></ul><ol start="3"><li>b</li></ol>'];
        yield 'quote and code' => ['<blockquote>a</blockquote><pre><code>b</code></pre>'];
        yield 'site links' => ['<a href="/ru/news/1">a</a><a href="rules">b</a><a href="#top">c</a><a href="//example.com/x">d</a>'];
        yield 'external links' => ['<a href="https://пример.рф/путь" title="t" rel="nofollow">a</a><a href="tel:123">b</a><a href="mailto:me">c</a>'];
        yield 'table' => ['<table border="1"><caption>c</caption><thead><tr><th scope="col" colspan="2">h</th></tr></thead><tbody><tr><td align="center">1</td><td rowspan="2">2</td></tr></tbody></table>'];
        yield 'text in an attribute' => ['<b title="&lt;img src onerror&gt;">a</b>'];
    }

    public function testImagesKeepAddressAltAndSize(): void
    {
        self::assertSame(
            '<img src="/uploads/a.webp" alt="Осада" width="640" height="360" loading="lazy" /><br /><img src="https://example.com/a.png" alt />',
            $this->sanitize('<img src="/uploads/a.webp" alt="Осада" width="640" height="360" loading="lazy"><br><img src=" https://example.com/a.png " alt="">'),
        );
        self::assertSame('<img src="data:image/png;base64,iVBORw0KGgo&#61;" />', $this->sanitize('<img src="data:image/png;base64,iVBORw0KGgo=">'));
    }

    public function testLinkInNewTabCannotReachTheSite(): void
    {
        self::assertSame('<a href="/x" target="_blank" rel="noopener">a</a>', $this->sanitize('<a href="/x" target="_blank">a</a>'));
        self::assertSame(
            '<a href="/x" target="_blank" rel="noopener nofollow sponsored">a</a>',
            $this->sanitize("<a href=\"/x\" target=\"_blank\" rel=\"Opener nofollow\n sponsored noopener\">a</a>"),
        );
        self::assertSame('<a href="/x" target="_blank" rel="noopener">a</a>', $this->sanitize('<a href="/x" target="window">a</a>'));
    }

    #[DataProvider('dangerousMarkup')]
    public function testDangerousMarkupIsRemoved(string $html, string $expected): void
    {
        self::assertSame($expected, $this->sanitize($html));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dangerousMarkup(): iterable
    {
        yield 'script' => ['<p>a</p><script>void 0</script><ScRiPt src="/x.js"></sCrIpT><p>b</p>', '<p>a</p><p>b</p>'];
        yield 'unclosed script' => ['<p>a</p><script>void 0', '<p>a</p>'];
        yield 'event handlers' => ['<img src="/a.png" onerror="void 0"><p ONCLICK=void(0)>a</p><b/onmouseover="void 0">b</b>', '<img src="/a.png" /><p>a</p><b>b</b>'];
        yield 'line break in a tag' => ["<img\nsrc=\"/a.png\"\nonerror\n=\n\"void 0\">", '<img src="/a.png" />'];
        yield 'frames and objects' => ['<p>a</p><iframe src="/admin">b</iframe><object data="/x">c</object><embed src="/x">', '<p>a</p>'];
        yield 'iframe document' => ['<p>a</p><iframe srcdoc="<script>void 0</script>"></iframe>', '<p>a</p>'];
        yield 'SVG and MathML' => [
            '<p>a</p><svg onload="void 0"><a href="javascript:void 0">b</a><script>void 0</script></svg><math><mtext>c</mtext></math>',
            '<p>a</p>',
        ];
        yield 'image tag ends SVG as in browsers' => ['<svg><style><img src="/a.png" onerror="void 0"></style></svg>', '<img src="/a.png" />'];
        yield 'styles and title' => ['<style>p { color: red }</style><title>t</title><p>a</p>', '<p>a</p>'];
        yield 'page-wide elements' => ['<base href="//example.com"><meta http-equiv="refresh" content="0"><link rel="stylesheet" href="/x"><p>a</p>', '<p>a</p>'];
        yield 'form' => ['<form action="/x"><p>a</p><input name="b"><button formaction="/y">c</button></form>', '<p>a</p>c'];
        yield 'attributes that affect the page' => ['<p id="__next_f" name="b" class="c" style="position:fixed" tabindex="1">a</p>', '<p>a</p>'];
        yield 'comments' => ['<p>a<!-- <b>b</b> --></p>', '<p>a</p>'];
        yield 'noscript' => ['<p>a</p><noscript><p>b</p></noscript>', '<p>a</p>'];
        yield 'srcset' => ['<img srcset="/a.png 1x, javascript:void(0) 2x">', '<img srcset="/a.png 1x" />'];
        yield 'invalid UTF-8' => ["<p onclick=void(0)>a\xFF</p>", ''];
        yield 'null character' => ["<p onclick\0=void(0)>a</p>", '<p>a</p>'];
    }

    #[DataProvider('dangerousAddresses')]
    public function testDangerousAddressIsRemoved(string $address): void
    {
        self::assertSame('<a>a</a>', $this->sanitize('<a href="'.$address.'">a</a>'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dangerousAddresses(): iterable
    {
        yield 'javascript' => ['javascript:void(0)'];
        yield 'mixed case and spaces' => [" \n JaVaScRiPt:void 0"];
        yield 'character references' => ['&#106;avascript&colon;void(0)'];
        yield 'tab inside' => ["java\tscript:void(0)"];
        yield 'encoded line break inside' => ['java&#10;script:void(0)'];
        yield 'leading control character' => ['&#1;javascript:void(0)'];
        yield 'vbscript' => ['vbscript:void(0)'];
        yield 'data' => ['data:text/html,x'];
        yield 'view-source' => ['view-source:javascript:void(0)'];
    }

    #[DataProvider('textsWithoutAllowedTags')]
    public function testTextLeftWithoutTagsStaysHtml(string $html, string $expected): void
    {
        self::assertSame($expected, $this->sanitize($html));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function textsWithoutAllowedTags(): iterable
    {
        yield 'special characters' => ['<script>void 0</script>R&D 1 < 2', '<div>R&amp;D 1 &lt; 2</div>'];
        yield 'escaped tag does not become a tag' => [
            '<script></script>&lt;img src onerror&gt; &amp;lt;b&amp;gt;',
            '<div>&lt;img src onerror&gt; &amp;lt;b&amp;gt;</div>',
        ];
        yield 'word in angle brackets does not remove the text' => ['Введите <login> и пароль', '<div>Введите  и пароль</div>'];
        yield 'nothing left' => [" <script>void 0</script>\n", ''];
    }

    #[DataProvider('longTexts')]
    public function testLongestTextIsSanitizedToTheEnd(string $filler): void
    {
        $ending = '<p onclick="void 0">конец</p><script>void 0</script>';
        $html = $this->sanitize($filler.$ending);

        self::assertStringEndsWith('<p>конец</p>', $html);
        self::assertGreaterThan(\strlen($filler), \strlen($html));
    }

    /**
     * Texts are limited to 100000 characters, see LongLocalizedTextRequest.
     *
     * @return iterable<string, array{string}>
     */
    public static function longTexts(): iterable
    {
        yield 'text' => ['<p>a</p>'.str_repeat('я', 99900)];
        yield 'four-byte characters and brackets' => [str_repeat('😀<', 49900)];
        yield 'paragraphs' => [str_repeat('<p>я</p>', 12400)];
        yield 'embedded image' => ['<img src="data:image/png;base64,'.str_repeat('Ab1/', 24900).'">'];
        yield 'nested elements' => [str_repeat('<div>', 9000).str_repeat('</div>', 9000)];
    }

    public function testTooComplexHtmlIsShownAsTextWithoutParsing(): void
    {
        $html = self::numbered('<p><b title=%d>x', 1500);

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $sanitized = $this->sanitize($html);
        $used = memory_get_peak_usage() - $before;

        self::assertTrue(new SymfonyRichTextSanitizer()->isTooComplex($html));
        self::assertSame('<div>'.implode(' ', array_fill(0, 1500, 'x')).'</div>', $sanitized);
        self::assertLessThan(8 * 1024 * 1024, $used);
    }

    #[DataProvider('tooComplexTexts')]
    public function testTooComplexHtmlKeepsOnlyItsText(string $html, string $expected): void
    {
        self::assertTrue(new SymfonyRichTextSanitizer()->isTooComplex($html));
        self::assertSame($expected, $this->sanitize($html));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tooComplexTexts(): iterable
    {
        yield 'fonts in list items' => [self::numbered('<li><font color=%1$d>%1$d', 500), '<div>'.implode(' ', range(1, 500)).'</div>'];
        yield 'links' => [self::numbered('<p><b><a href="/news/%1$d" title="%1$d">%1$d', 1000), '<div>'.implode(' ', range(1, 1000)).'</div>'];
        yield 'many attributes' => ['<p><b '.self::numbered('a%d ', 1000).'>x'.str_repeat('<p>y', 2000), '<div>x'.str_repeat(' y', 2000).'</div>'];
        yield 'special characters' => [
            self::numbered('<p><b title=%d>', 1500)."<p>R&amp;D &lt;script&gt; \"q\"\u{A0}<script>void 0</script>\xFF",
            "<div>R&amp;D &lt;script&gt; &quot;q&quot;\u{A0} void 0 \u{FFFD}</div>",
        ];
        yield 'no text' => [self::numbered('<p><b title=%d>', 1500), ''];
        yield 'long attribute repeated in paragraphs' => [
            '<p><b title="'.str_repeat('@', 60000).'">x'.str_repeat('<p>x', 46),
            '<div>x'.str_repeat(' x', 46).'</div>',
        ];
    }

    /**
     * A page of a list keeps the sanitized texts of all its items, so they may not be much longer than the texts.
     */
    public function testSanitizedHtmlMuchLongerThanTheTextIsShownAsText(): void
    {
        $html = self::numbered('<p><b title=%d>x', 100);
        self::assertFalse(RichTextParsingCost::exceeds($html, 8 * 1024 * 1024), 'Cheap enough to parse.');

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $sanitized = $this->sanitize($html);
        $used = memory_get_peak_usage() - $before;

        self::assertTrue(new SymfonyRichTextSanitizer()->isTooComplex($html));
        self::assertSame('<div>'.implode(' ', array_fill(0, 100, 'x')).'</div>', $sanitized);
        self::assertLessThan(8 * 1024 * 1024, $used);
    }

    public function testAttributesRepeatedInParagraphsAreLimitedByTheirSanitizedLength(): void
    {
        foreach (['@', '&', '=', '+', '`', '"'] as $character) {
            $html = '<p><b title=\''.str_repeat($character, 2000).'\'>x'.str_repeat('<p>x', 20);
            $sanitized = $this->sanitize($html);

            self::assertLessThanOrEqual(64 * 1024, \strlen($sanitized), $character);
        }
    }

    #[DataProvider('editorTexts')]
    public function testTextsFromEditorsAreNotTooComplex(string $html, string $kept): void
    {
        self::assertFalse(new SymfonyRichTextSanitizer()->isTooComplex($html));
        self::assertStringContainsString($kept, $this->sanitize($html));
    }

    /**
     * Texts of up to 100000 characters, see LongLocalizedTextRequest.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function editorTexts(): iterable
    {
        $word = static fn (int $number): string => '<p class=MsoNormal style=\'margin-bottom:0cm;line-height:normal\'><b><span lang=EN-US style=\'font-size:12.0pt;font-family:"Times New Roman",serif\'>Раздел '.$number.'.</span></b><span style=\'font-size:12.0pt\'> Обычный текст абзаца, <i>курсив</i> и <a href="https://example.com/news/'.$number.'">ссылка '.$number.'</a>, ещё немного текста.<o:p></o:p></span></p>'."\n";
        $wordDocument = '<html xmlns:o="urn:schemas-microsoft-com:office:office"><head><meta http-equiv=Content-Type content="text/html; charset=utf-8"><title>Документ</title><!--[if gte mso 9]><xml><o:DocumentProperties><o:Author>A</o:Author></o:DocumentProperties></xml><![endif]--><style><!-- p.MsoNormal {margin:0cm;} --></style></head><body lang=RU><div class=WordSection1>'."\n";

        yield 'Word' => [self::fill('', $word, ''), '<b><span lang="EN-US">Раздел 1.</span></b>'];
        yield 'Word with unclosed b and i' => [
            self::fill('', static fn (int $number): string => str_replace(['</b>', '</i>'], '', $word($number)), ''),
            '<b><span lang="EN-US">Раздел 1.</span><span> Обычный текст абзаца, <i>курсив',
        ];
        yield 'Word document' => [self::fill($wordDocument, $word, '</div></body></html>'), '<i>курсив</i>'];
        yield 'Word list' => [
            self::fill('', static fn (int $number): string => '<p class=MsoListParagraphCxSpMiddle style=\'text-indent:-18.0pt\'><![if !supportLists]><span style=\'font-family:Symbol\'>·<span>&nbsp;&nbsp; </span></span><![endif]><b>Пункт '.$number.'</b> <i>пояснение</i><o:p></o:p></p>'."\n", ''),
            '<b>Пункт 1</b> <i>пояснение</i>',
        ];
        yield 'web editor' => [
            self::fill('', static fn (int $number): string => '<h2>Заголовок '.$number.'</h2><p>Текст с <strong>жирным</strong>, <em>курсивом</em>, <a href="/ru/news/'.$number.'">ссылкой</a> и<br>переносом.</p><ul><li>один</li><li>два</li></ul>', ''),
            '<h2>Заголовок 1</h2><p>Текст с <strong>жирным</strong>',
        ];
        yield 'Word with unclosed b and i in short paragraphs' => [
            self::fill('', static fn (int $number): string => '<p class=MsoNormal><b><span lang=EN-US>R.</span><span> T <i>k<o:p></o:p></span></p>', ''),
            '<p><b><span lang="EN-US">R.</span><span> T <i>k</i></span></b></p>',
        ];
        yield 'unclosed formatting in a few paragraphs' => [str_repeat('<p><b>a<i>b<u>c<font color=red>d', 300), '<p><b>a<i>b<u>c'];
    }

    public function testPlainTextIsNotTooComplex(): void
    {
        self::assertFalse(new SymfonyRichTextSanitizer()->isTooComplex(str_repeat('я <', 33000)));
        self::assertFalse(new SymfonyRichTextSanitizer()->isTooComplex(''));
    }

    private function sanitize(string $text): string
    {
        return new SymfonyRichTextSanitizer()->sanitize($text);
    }

    private static function numbered(string $format, int $count): string
    {
        return implode('', array_map(static fn (int $number): string => \sprintf($format, $number), range(1, $count)));
    }

    /**
     * @param callable(int): string $part
     */
    private static function fill(string $start, callable $part, string $end): string
    {
        $text = $start;

        for ($number = 1; mb_strlen($text.$part($number).$end) <= 100000; ++$number) {
            $text .= $part($number);
        }

        return $text.$end;
    }
}
