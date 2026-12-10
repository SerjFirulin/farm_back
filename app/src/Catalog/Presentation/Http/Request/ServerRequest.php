<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Application\Admin\ServerData;
use App\Catalog\Domain\Attribute\AttributeValueInput;
use App\Catalog\Domain\Attribute\CustomAttributeInput;
use App\Catalog\Domain\Model\ServerProfile;
use App\Shared\Presentation\Http\Request\LocalizedTextRequest;
use App\Shared\Presentation\Http\Request\NoNullCharacter;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ServerRequest
{
    /**
     * @param list<AttributeValueRequest>  $attributes
     * @param list<CustomAttributeRequest> $customAttributes
     */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        #[NoNullCharacter]
        public string $name,

        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 2048)]
        public string $url,

        #[Assert\Positive]
        public ?int $templateId = null,

        #[Assert\Valid]
        public ?LocalizedTextRequest $description = null,

        #[Assert\PositiveOrZero]
        public int $likesCount = 0,

        #[Assert\PositiveOrZero]
        public int $online = 0,

        #[Assert\PositiveOrZero]
        public ?int $maxOnline = null,

        #[Assert\Date]
        public ?string $openingDate = null,

        #[Assert\Valid]
        public array $attributes = [],

        #[Assert\Valid]
        public array $customAttributes = [],

        public bool $isActive = true,

        /** Uploaded image id; null removes the logo. */
        #[Assert\Positive]
        public ?int $logoId = null,
    ) {
    }

    public function toData(): ServerData
    {
        $openingDate = null === $this->openingDate
            ? null
            : \DateTimeImmutable::createFromFormat('!Y-m-d', $this->openingDate);

        if (false === $openingDate) {
            throw new \LogicException('Opening date is validated before conversion.');
        }

        return new ServerData(
            $this->templateId,
            new ServerProfile(
                trim($this->name),
                trim($this->url),
                $this->description?->toLocalizedText(),
                $this->likesCount,
                $this->online,
                $this->maxOnline,
                $openingDate,
            ),
            array_map(static fn (AttributeValueRequest $value): AttributeValueInput => $value->toInput(), $this->attributes),
            array_map(static fn (CustomAttributeRequest $value): CustomAttributeInput => $value->toInput(), $this->customAttributes),
            $this->isActive,
            $this->logoId,
        );
    }
}
