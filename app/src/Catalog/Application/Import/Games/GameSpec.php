<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\Games;

use App\Catalog\Application\Import\LogoSpec;
use App\Catalog\Domain\Model\AttributeField;
use App\Shared\Domain\LocalizedText;

/**
 * One game of the data file: what must exist in the catalog for it.
 * A game without a template is a "news" game: it gets neither a template nor catalog groups.
 */
final readonly class GameSpec
{
    /**
     * @param list<AttributeField> $fields empty when there is no template
     * @param list<GroupSpec>      $groups empty when there is no template
     */
    public function __construct(
        public string $slug,
        public LocalizedText $name,
        public int $position,
        public LogoSpec $logo,
        public ?string $templateName,
        public array $fields,
        public array $groups,
        public ?GameSeoSpec $seo,
        public ?GameDescriptionSpec $description,
    ) {
    }
}
