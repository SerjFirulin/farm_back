<?php

declare(strict_types=1);

namespace App\Shared\Application\Html;

/**
 * Makes a text written in the administration, plain or HTML, safe to show on the site.
 */
interface RichTextSanitizer
{
    /**
     * The site shows a text as HTML when it matches /<[a-z][\s\S]*>/i and as plain text otherwise.
     * A text shown as plain is returned unchanged. Any other result is either empty or sanitized HTML
     * with at least one tag, so the site does not show its entities literally.
     *
     * HTML too complex to parse within the memory limit, or whose sanitized HTML is much longer than the text,
     * is returned as its text without markup.
     */
    public function sanitize(string $text): string;

    /**
     * Whether sanitize() returns this text without markup because it is HTML too complex for the site.
     */
    public function isTooComplex(string $text): bool;
}
