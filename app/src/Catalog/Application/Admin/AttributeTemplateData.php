<?php

declare(strict_types=1);

namespace App\Catalog\Application\Admin;

use App\Catalog\Domain\Model\AttributeField;

final readonly class AttributeTemplateData
{
    /**
     * @param list<AttributeField> $fields
     */
    public function __construct(
        public string $name,
        public ?string $description,
        public array $fields,
    ) {
    }
}
