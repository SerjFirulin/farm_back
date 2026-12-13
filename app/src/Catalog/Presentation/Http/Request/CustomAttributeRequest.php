<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Domain\Attribute\CustomAttributeInput;
use App\Catalog\Domain\Model\AttributeType;
use App\Shared\Presentation\Http\Request\ShortLocalizedTextRequest;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CustomAttributeRequest
{
    public function __construct(
        #[Assert\NotBlank]
        public string $key,

        #[Assert\NotBlank]
        #[Assert\Choice(choices: ['text', 'number', 'boolean', 'date'])]
        public string $type,

        #[Assert\Valid]
        public ShortLocalizedTextRequest $label,

        #[Assert\NotNull]
        public mixed $value = null,

        #[Assert\PositiveOrZero]
        public int $position = 0,
    ) {
    }

    public function toInput(): CustomAttributeInput
    {
        return new CustomAttributeInput($this->key, AttributeType::from($this->type), $this->label->toLocalizedText(), $this->position, $this->value);
    }
}
