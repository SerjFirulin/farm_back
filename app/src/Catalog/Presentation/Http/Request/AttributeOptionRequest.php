<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Domain\Model\AttributeOption;
use App\Shared\Presentation\Http\Request\ShortLocalizedTextRequest;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class AttributeOptionRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public string $value,

        #[Assert\Valid]
        public ShortLocalizedTextRequest $label,
    ) {
    }

    public function toOption(): AttributeOption
    {
        return new AttributeOption($this->value, $this->label->toLocalizedText());
    }
}
