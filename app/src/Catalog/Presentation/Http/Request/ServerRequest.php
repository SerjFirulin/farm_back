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

        /** Server address. Only an absolute http(s) address becomes a link on the site; other values show as text. ftp:, javascript: and //host are rejected with 422. */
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

        /** VIP mark on the site: true for a server placed by the administration, false for an imported one (T-136). Omitted or null: true for a new server, unchanged on update. */
        public ?bool $isVip = null,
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

    /**
     * The address is rendered as a link: only http and https schemes are allowed. The check mirrors how
     * browsers read a scheme (leading control characters and spaces are skipped, tabs and line breaks
     * are dropped, case is ignored). An address without a scheme and a dotted host with a port
     * (mc.example.com:25565) are accepted as before. A protocol-relative address (//host, and \\host,
     * /\host, \/host, which browsers read the same way) is rejected: it would point to a foreign host.
     */
    #[Assert\Callback]
    public function validateUrlScheme(ExecutionContextInterface $context): void
    {
        $url = ltrim(str_replace(["\t", "\r", "\n"], '', $this->url), "\x00..\x20");

        if (1 === preg_match('~^[/\\\\]{2}~', $url)) {
            $context->buildViolation('Only http and https addresses are allowed.')
                ->atPath('url')
                ->setCode('url_scheme_not_allowed')
                ->addViolation();

            return;
        }

        if (1 !== preg_match('/^([a-z][a-z0-9+.\-]*):(.*)$/is', $url, $matches)) {
            return;
        }

        $scheme = strtolower($matches[1]);
        if ('http' === $scheme || 'https' === $scheme) {
            return;
        }

        $isHostWithPort = str_contains($scheme, '.') && 1 === preg_match('~^\d{1,5}(?:[/?#]|$)~', $matches[2]);
        if ($isHostWithPort) {
            return;
        }

        $context->buildViolation('Only http and https addresses are allowed.')
            ->atPath('url')
            ->setCode('url_scheme_not_allowed')
            ->addViolation();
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
            $this->isVip,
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
