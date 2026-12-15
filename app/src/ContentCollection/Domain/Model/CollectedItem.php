<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * One source record considered by a section: added or skipped with a reason.
 * Texts come from an external source, so they are cut to the stored limits and only http(s) links are kept.
 */
final readonly class CollectedItem
{
    public const int TEXT_MAX_LENGTH = 255;
    public const int URL_MAX_LENGTH = 2048;

    public ?string $title;

    public ?string $subtitle;

    public ?string $sourceUrl;

    public function __construct(
        public ItemOutcome $outcome,
        public ?ItemReason $reason,
        ?string $title,
        ?string $subtitle,
        ?string $sourceUrl,
        public ?EntityRef $entity,
    ) {
        if ((ItemOutcome::Skipped === $outcome) !== (null !== $reason)) {
            throw new \InvalidArgumentException('A skipped item needs a reason, an added one has none.');
        }

        $this->title = self::text($title);
        $this->subtitle = self::text($subtitle);
        $this->sourceUrl = self::url($sourceUrl);
    }

    public static function added(?string $title, ?string $subtitle, ?string $sourceUrl, ?EntityRef $entity): self
    {
        return new self(ItemOutcome::Added, null, $title, $subtitle, $sourceUrl, $entity);
    }

    public static function skipped(ItemReason $reason, ?string $title, ?string $subtitle, ?string $sourceUrl, ?EntityRef $entity = null): self
    {
        return new self(ItemOutcome::Skipped, $reason, $title, $subtitle, $sourceUrl, $entity);
    }

    private static function text(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', mb_scrub($value)));

        return '' === $clean ? null : mb_substr($clean, 0, self::TEXT_MAX_LENGTH);
    }

    private static function url(?string $value): ?string
    {
        if (null === $value || \strlen($value) > self::URL_MAX_LENGTH || 1 !== preg_match('~^https?://[^\s\x00-\x1F\x7F]+$~iD', $value)) {
            return null;
        }

        return $value;
    }
}
