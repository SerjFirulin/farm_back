<?php

declare(strict_types=1);

namespace App\News\Presentation\Http\Request;

use App\Shared\Domain\LocalizedText;
use App\Shared\Presentation\Http\Request\NoNullCharacter;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Description or keywords, {"ru": "...", "en": "..."}: both languages are optional, an empty one is generated on the site.
 */
final readonly class NewsSeoTextRequest
{
    public const int MAX_LENGTH = 500;

    public function __construct(
        #[Assert\Length(max: self::MAX_LENGTH, normalizer: 'mb_trim')]
        #[NoNullCharacter]
        public ?string $ru = null,

        #[Assert\Length(max: self::MAX_LENGTH, normalizer: 'mb_trim')]
        #[NoNullCharacter]
        public ?string $en = null,
    ) {
    }

    public function toLocalizedText(): ?LocalizedText
    {
        return LocalizedText::fromOptional(['ru' => $this->ru, 'en' => $this->en]);
    }
}
