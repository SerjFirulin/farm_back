<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * PostgreSQL cannot store U+0000 in JSONB texts.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class NoNullCharacter extends Assert\Compound
{
    protected function getConstraints(array $options): array
    {
        return [
            // The empty htmlPattern keeps this technical check out of the generated OpenAPI contract.
            new Assert\Regex(
                pattern: '/\x00/',
                message: 'This value must not contain null characters.',
                htmlPattern: '',
                match: false,
            ),
        ];
    }
}
