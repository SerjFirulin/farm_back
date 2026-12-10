<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Html;

use Symfony\Component\HtmlSanitizer\Parser\NativeParser;
use Symfony\Component\HtmlSanitizer\Parser\ParserInterface;

/**
 * Prepares the parsed tree for the sanitizer, which still checks every element and attribute afterwards.
 */
final readonly class RichTextParser implements ParserInterface
{
    private const string HTML_WHITESPACE = " \t\n\f\r";

    private NativeParser $parser;

    public function __construct()
    {
        $this->parser = new NativeParser();
    }

    public function parse(string $html, string $context = 'body'): ?\Dom\Node
    {
        $root = $this->parser->parse($html, $context);

        if (!$root instanceof \Dom\Element) {
            return null;
        }

        // The sanitizer ignores rules for head elements inside a body and would keep their content as text.
        foreach ($root->querySelectorAll('style, title') as $element) {
            $element->parentNode?->removeChild($element);
        }

        // Browsers ignore spaces around a URL, the sanitizer rejects or encodes them.
        foreach (['href', 'src'] as $attribute) {
            foreach ($root->querySelectorAll('['.$attribute.']') as $element) {
                $element->setAttribute($attribute, trim($element->getAttribute($attribute) ?? '', self::HTML_WHITESPACE));
            }
        }

        foreach ($root->querySelectorAll('a[target]') as $link) {
            $link->setAttribute('rel', $this->withNoopener($link->getAttribute('rel') ?? ''));
        }

        return $root;
    }

    private function withNoopener(string $rel): string
    {
        $linkTypes = array_filter(
            explode(' ', strtolower(strtr($rel, "\t\n\f\r", '    '))),
            static fn (string $linkType): bool => !\in_array($linkType, ['', 'opener', 'noopener'], true),
        );

        return implode(' ', ['noopener', ...$linkTypes]);
    }
}
