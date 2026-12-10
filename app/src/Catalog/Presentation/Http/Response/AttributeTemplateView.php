<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Response;

use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeTemplate;

/**
 * @phpstan-import-type AttributeFieldData from AttributeField
 */
final readonly class AttributeTemplateView
{
    /**
     * @param list<AttributeFieldData> $fields
     */
    public function __construct(
        public int $id,
        public int $gameId,
        public string $name,
        public ?string $description,
        public array $fields,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromTemplate(AttributeTemplate $template): self
    {
        return new self(
            $template->id(),
            $template->game()->id(),
            $template->name(),
            $template->description(),
            array_map(static fn (AttributeField $field): array => $field->toArray(), $template->fields()),
            $template->createdAt(),
            $template->updatedAt(),
        );
    }
}
