<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\Games;

use App\Catalog\Domain\Model\AttributeField;
use App\Shared\Domain\LocalizedText;

/**
 * One game of the data file: what must exist in the catalog for it.
 */
final readonly class GameSpec
{
    /**
     * @param list<AttributeField> $fields
     * @param list<GroupSpec>      $groups
     */
    public function __construct(
        public string $slug,
        public LocalizedText $name,
        public int $position,
        public string $logoFile,
        public string $templateName,
        public array $fields,
        public array $groups,
        public ?LocalizedText $metaTitle,
        public ?LocalizedText $metaDescription,
        public ?LocalizedText $metaKeywords,
    ) {
    }
}
