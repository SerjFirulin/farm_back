<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Domain\Attribute\AttributeValueInput;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Value of a template field; its type is checked against the template field.
 */
final readonly class AttributeValueRequest
{
    public function __construct(
        #[Assert\NotBlank]
        public string $key,

        public mixed $value = null,
    ) {
    }

    public function toInput(): AttributeValueInput
    {
        return new AttributeValueInput($this->key, $this->value);
    }
}
