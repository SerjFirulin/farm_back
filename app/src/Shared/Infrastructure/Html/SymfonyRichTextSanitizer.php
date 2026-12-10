<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Html;

use App\Shared\Application\Html\RichTextSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final readonly class SymfonyRichTextSanitizer implements RichTextSanitizer
{
    private const array COMMON_ATTRIBUTES = ['title', 'lang', 'dir'];

    /** Attributes allowed in addition to the common ones. */
    private const array ALLOWED_ELEMENTS = [
        'p' => ['align'],
        'div' => ['align'],
        'h1' => ['align'],
        'h2' => ['align'],
        'h3' => ['align'],
        'h4' => ['align'],
        'h5' => ['align'],
        'h6' => ['align'],
        'br' => [],
        'hr' => [],
        'wbr' => [],
        'center' => [],
        'section' => [],
        'article' => [],
        'header' => [],
        'footer' => [],
        'aside' => [],
        'address' => [],
        'blockquote' => ['cite'],
        'pre' => [],
        'figure' => [],
        'figcaption' => [],
        'details' => ['open'],
        'summary' => [],

        'span' => [],
        'strong' => [],
        'b' => [],
        'em' => [],
        'i' => [],
        'u' => [],
        's' => [],
        'strike' => [],
        'del' => ['cite', 'datetime'],
        'ins' => ['cite', 'datetime'],
        'mark' => [],
        'small' => [],
        'big' => [],
        'sub' => [],
        'sup' => [],
        'font' => ['color', 'size'],
        'code' => [],
        'kbd' => [],
        'samp' => [],
        'var' => [],
        'tt' => [],
        'q' => ['cite'],
        'cite' => [],
        'abbr' => [],
        'dfn' => [],
        'time' => ['datetime'],

        'ul' => ['type'],
        'ol' => ['type', 'start', 'reversed'],
        'li' => ['value'],
        'dl' => [],
        'dt' => [],
        'dd' => [],

        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'srcset', 'sizes', 'alt', 'width', 'height', 'align', 'loading'],
        'picture' => [],
        'source' => ['srcset', 'sizes', 'media', 'type', 'width', 'height'],

        'table' => ['border', 'cellpadding', 'cellspacing', 'width', 'align'],
        'caption' => ['align'],
        'colgroup' => ['span', 'width'],
        'col' => ['span', 'width'],
        'thead' => [],
        'tbody' => [],
        'tfoot' => [],
        'tr' => ['align', 'valign'],
        'th' => ['colspan', 'rowspan', 'scope', 'align', 'valign', 'width', 'height'],
        'td' => ['colspan', 'rowspan', 'align', 'valign', 'width', 'height'],
    ];

    /** Removed with their content, which is code, a form value or a fallback that browsers do not show. */
    private const array DROPPED_ELEMENTS = [
        'script', 'noscript', 'template', 'svg', 'math',
        'iframe', 'frameset', 'noframes', 'object', 'embed', 'noembed', 'applet',
        'audio', 'video', 'canvas',
        'select', 'datalist', 'textarea',
    ];

    /**
     * Upper estimate of the memory for elements the parser creates again, see RichTextParsingCost. Texts of
     * 100000 characters from Word or a web editor are estimated at 0, Word HTML with unclosed b and i in every
     * paragraph at about 4 MB. The texts are sanitized one by one, so a request stays far below 128 MB.
     */
    private const int PARSING_COST_LIMIT = 8 * 1024 * 1024;

    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        // Other elements lose only their tags: a word in angle brackets must not remove the text after it.
        $config = new HtmlSanitizerConfig()
            ->defaultAction(HtmlSanitizerAction::Block)
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            // Only images use media URLs here, and browsers run no scripts in an image, even in an SVG from a data URL.
            ->allowMediaSchemes(['http', 'https', 'data'])
            ->allowRelativeMedias()
            // The default limit silently cuts the text; its length is limited when it is saved.
            ->withMaxInputLength(-1);

        foreach (self::ALLOWED_ELEMENTS as $element => $attributes) {
            $config = $config->allowElement($element, [...self::COMMON_ATTRIBUTES, ...$attributes]);
        }

        foreach (self::DROPPED_ELEMENTS as $element) {
            $config = $config->dropElement($element);
        }

        $this->sanitizer = new HtmlSanitizer($config, new RichTextParser());
    }

    public function sanitize(string $text): string
    {
        if (!$this->isShownAsHtml($text)) {
            return $text;
        }

        if (RichTextParsingCost::exceeds($text, self::PARSING_COST_LIMIT)) {
            return $this->withoutMarkup($text);
        }

        $html = trim($this->sanitizer->sanitize($text));

        // The sanitizer encodes "<" in texts and attributes, so a remaining one starts a tag.
        if ('' === $html || str_contains($html, '<')) {
            return $html;
        }

        return '<div>'.$html.'</div>';
    }

    public function isTooComplex(string $text): bool
    {
        return $this->isShownAsHtml($text) && RichTextParsingCost::exceeds($text, self::PARSING_COST_LIMIT);
    }

    /**
     * Tags are cut without parsing; a space in place of each one keeps the words of adjacent paragraphs apart.
     */
    private function withoutMarkup(string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/[ \t\n\f\r]+/', ' ', $text));

        return '' === $text ? '' : '<div>'.htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8').'</div>';
    }

    /**
     * Same answer as /<[a-z][\s\S]*>/i on the site, without its backtracking on long texts. The pattern works
     * on bytes, so invalid UTF-8 does not matter, and a failed match counts as HTML.
     */
    private function isShownAsHtml(string $text): bool
    {
        $lastTagEnd = strrpos($text, '>');

        return false !== $lastTagEnd && 0 !== preg_match('/<[a-zA-Z]/', substr($text, 0, $lastTagEnd));
    }
}
