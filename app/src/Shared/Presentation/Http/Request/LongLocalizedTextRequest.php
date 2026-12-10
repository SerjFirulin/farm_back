<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Request;

use App\Shared\Domain\LocalizedText;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * {"ru": "...", "en": "..."} for long texts such as article bodies; Russian is required.
 */
final readonly class LongLocalizedTextRequest
{
    public const int MAX_LENGTH = 100000;

    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: self::MAX_LENGTH)]
        #[NoNullCharacter]
        public string $ru,

        #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
        #[Assert\Length(max: self::MAX_LENGTH)]
        #[NoNullCharacter]
        public ?string $en = null,
    ) {
    }

    public function toLocalizedText(): LocalizedText
    {
        return new LocalizedText(['ru' => $this->ru, 'en' => $this->en]);
    }
}
