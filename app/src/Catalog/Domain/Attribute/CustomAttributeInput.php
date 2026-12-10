<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Attribute;

use App\Catalog\Domain\Model\AttributeType;
use App\Shared\Domain\LocalizedText;

/**
 * A characteristic of a single server that is not part of its template.
 */
final readonly class CustomAttributeInput
{
    public function __construct(
        public string $key,
        public AttributeType $type,
        public LocalizedText $label,
        public int $position,
        public mixed $value,
    ) {
    }
}
