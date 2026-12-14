<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

use App\Catalog\Domain\Model\AttributeTemplate;
use App\Catalog\Domain\Model\AttributeType;
use App\Shared\Domain\LocalizedText;

/**
 * A chronicle of a game: an option of its filterable "chronicles" attribute. The code is a part of the page address.
 */
final readonly class Chronicle
{
    public const string ATTRIBUTE_KEY = AttributeTemplate::CHRONICLES_KEY;

    public function __construct(
        public string $code,
        public LocalizedText $name,
        public AttributeType $attributeType,
    ) {
    }
}
