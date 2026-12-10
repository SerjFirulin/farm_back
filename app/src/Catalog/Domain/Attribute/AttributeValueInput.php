<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Attribute;

/**
 * Raw value of a template field as received from the administrator; its type is checked against the field.
 */
final readonly class AttributeValueInput
{
    public function __construct(
        public string $key,
        public mixed $value,
    ) {
    }
}
