<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

use App\Catalog\Domain\Model\AttributeType;

/**
 * Server matches when its attribute has any of the values (select, boolean) or contains any of them (multi_select).
 */
final readonly class AttributeFilter
{
    /**
     * @param non-empty-list<string|bool> $values
     */
    public function __construct(
        public string $key,
        public AttributeType $type,
        public array $values,
    ) {
    }
}
