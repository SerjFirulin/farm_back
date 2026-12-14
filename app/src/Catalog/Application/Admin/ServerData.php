<?php

declare(strict_types=1);

namespace App\Catalog\Application\Admin;

use App\Catalog\Domain\Attribute\AttributeValueInput;
use App\Catalog\Domain\Attribute\CustomAttributeInput;
use App\Catalog\Domain\Model\ServerProfile;

final readonly class ServerData
{
    /**
     * @param list<AttributeValueInput>  $attributes
     * @param list<CustomAttributeInput> $customAttributes
     */
    public function __construct(
        public ?int $templateId,
        public ServerProfile $profile,
        public array $attributes,
        public array $customAttributes,
        public bool $active,
        public ?int $logoId,
        /** VIP mark of a server placed by the administration; null keeps the current value (true for a new server). */
        public ?bool $vip = null,
    ) {
    }
}
