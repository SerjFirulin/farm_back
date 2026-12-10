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
     */
    public function sanitize(string $text): string;
}
