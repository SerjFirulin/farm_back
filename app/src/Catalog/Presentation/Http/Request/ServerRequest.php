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
use Symfony\Component\Validator\Context\ExecutionContextInterface;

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

        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Date]
        public ?string $openingDate = null,

        /** Moscow time HH:MM; required together with the opening date. */
        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Time(withSeconds: false)]
        public ?string $openingTime = null,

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

    /**
     * Opening date and time are set and cleared together.
     */
    #[Assert\Callback]
    public function validateOpeningMoment(ExecutionContextInterface $context): void
    {
        if (null !== $this->openingDate && null === $this->openingTime) {
            self::addBlankViolation($context, 'openingTime');
        }

        if (null === $this->openingDate && null !== $this->openingTime) {
            self::addBlankViolation($context, 'openingDate');
        }
    }

    public function toData(): ServerData
    {
        $openingDate = null === $this->openingDate
            ? null
            : \DateTimeImmutable::createFromFormat('!Y-m-d', $this->openingDate);

        if (false === $openingDate) {
            throw new \LogicException('Opening date is validated before conversion.');
        }

        $openingTime = null === $this->openingTime
            ? null
            : \DateTimeImmutable::createFromFormat('!H:i', $this->openingTime);

        if (false === $openingTime) {
            throw new \LogicException('Opening time is validated before conversion.');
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
                $openingTime,
            ),
            array_map(static fn (AttributeValueRequest $value): AttributeValueInput => $value->toInput(), $this->attributes),
            array_map(static fn (CustomAttributeRequest $value): CustomAttributeInput => $value->toInput(), $this->customAttributes),
            $this->isActive,
            $this->logoId,
        );
    }

    private static function addBlankViolation(ExecutionContextInterface $context, string $property): void
    {
        $context->buildViolation((new Assert\NotBlank())->message)
            ->atPath($property)
            ->setCode(Assert\NotBlank::IS_BLANK_ERROR)
            ->addViolation();
    }
}
