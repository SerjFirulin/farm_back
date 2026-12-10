<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Application\Admin\AttributeTemplateData;
use App\Catalog\Domain\Model\AttributeField;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class AttributeTemplateRequest
{
    /**
     * @param list<AttributeFieldRequest> $fields
     */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        public string $name,

        #[Assert\Valid]
        public array $fields,

        #[Assert\Length(max: 10000)]
        public ?string $description = null,
    ) {
    }

    public function toData(): AttributeTemplateData
    {
        return new AttributeTemplateData(
            trim($this->name),
            $this->description,
            array_map(static fn (AttributeFieldRequest $field): AttributeField => $field->toField(), $this->fields),
        );
    }
}
