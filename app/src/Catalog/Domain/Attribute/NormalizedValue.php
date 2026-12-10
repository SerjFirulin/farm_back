<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Attribute;

final readonly class NormalizedValue
{
    public function __construct(
        public mixed $value,
    ) {
    }
}
