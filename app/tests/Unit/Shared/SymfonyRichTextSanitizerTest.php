<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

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

    private function sanitize(string $text): string
    {
        return new SymfonyRichTextSanitizer()->sanitize($text);
    }
}
