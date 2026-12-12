<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeOption;
use App\Catalog\Domain\Model\AttributeType;
use App\Shared\Presentation\Http\Request\ShortLocalizedTextRequest;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class AttributeFieldRequest
{
    /**
     * @param list<AttributeOptionRequest> $options
     */
    public function __construct(
        #[Assert\NotBlank]
        public string $key,

        #[Assert\NotBlank]
        #[Assert\Choice(callback: [AttributeType::class, 'values'])]
        public string $type,

        #[Assert\Valid]
        public ShortLocalizedTextRequest $label,

        public bool $required = false,

        public bool $filterable = false,

        #[Assert\PositiveOrZero]
        public int $position = 0,

        #[Assert\Valid]
        public array $options = [],
    ) {
    }

    public function toField(): AttributeField
    {
        return new AttributeField(
            $this->key,
            AttributeType::from($this->type),
            $this->label->toLocalizedText(),
            $this->required,
            $this->filterable,
            $this->position,
            array_map(static fn (AttributeOptionRequest $option): AttributeOption => $option->toOption(), $this->options),
        );
    }
}
