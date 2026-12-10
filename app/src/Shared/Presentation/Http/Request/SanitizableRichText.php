<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Request;

use App\Shared\Presentation\Http\Validator\SanitizableRichTextValidator;
use Symfony\Component\Validator\Constraint;

/**
 * A text that the site can show with its markup: the public API would return HTML too complex to parse
 * without the markup (T-031).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class SanitizableRichText extends Constraint
{
    public string $message = 'This HTML is too complex to be shown on the site: it has too many unclosed formatting tags (b, i, font, a…) or too long attributes in them. Close the tags or remove some of the formatting.';

    public function validatedBy(): string
    {
        return SanitizableRichTextValidator::class;
    }
}
