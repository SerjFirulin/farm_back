<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Request;

use App\Shared\Domain\LocalizedText;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Short text up to 255 characters per language (names, titles, labels, SEO title). {"ru": "...", "en": "..."}: the Russian text is the required base, English is optional.
 */
final readonly class ShortLocalizedTextRequest
{
    public const int MAX_LENGTH = 255;

    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: self::MAX_LENGTH, normalizer: 'trim')]
        #[NoNullCharacter]
        public string $ru,

        #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
        #[Assert\Length(max: self::MAX_LENGTH, normalizer: 'trim')]
        #[NoNullCharacter]
        public ?string $en = null,
    ) {
    }

    public function toLocalizedText(): LocalizedText
    {
        return new LocalizedText(['ru' => $this->ru, 'en' => $this->en]);
    }
}
