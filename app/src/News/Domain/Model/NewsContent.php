<?php

declare(strict_types=1);

namespace App\News\Domain\Model;

use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * Translated texts of a news item.
 */
final readonly class NewsContent
{
    public const int TITLE_MAX_LENGTH = 255;
    public const int SHORT_DESCRIPTION_MAX_LENGTH = 1000;

    public function equals(self $other): bool
    {
        return $this->title->toArray() === $other->title->toArray()
            && $this->shortDescription?->toArray() === $other->shortDescription?->toArray()
            && $this->content->toArray() === $other->content->toArray();
    }

    public function __construct(
        public LocalizedText $title,
        public ?LocalizedText $shortDescription,
        public LocalizedText $content,
    ) {
        foreach ($title->toArray() as $text) {
            if (mb_strlen($text) > self::TITLE_MAX_LENGTH) {
                throw new DomainRuleViolation('invalid_news_title', \sprintf('Title must not be longer than %d characters.', self::TITLE_MAX_LENGTH));
            }
        }

        foreach ($shortDescription?->toArray() ?? [] as $text) {
            if (mb_strlen($text) > self::SHORT_DESCRIPTION_MAX_LENGTH) {
                throw new DomainRuleViolation('invalid_news_short_description', \sprintf('Short description must not be longer than %d characters.', self::SHORT_DESCRIPTION_MAX_LENGTH));
            }
        }
    }
}
