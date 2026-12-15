<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * One source record considered by a section: added, changed or skipped with a reason.
 * Texts come from an external source or the AI service, so they are cut to the stored limits, control characters
 * are removed and only http(s) links are kept.
 */
final readonly class CollectedItem
{
    public const int TEXT_MAX_LENGTH = 255;
    public const int URL_MAX_LENGTH = 2048;
    public const int NOTE_MAX_LENGTH = 200;

    public ?string $title;

    public ?string $subtitle;

    public ?string $sourceUrl;

    /** Label of the outcome on the admin screen, for example "Опубликована" or "Был бы добавлен". */
    public string $outcomeText;

    public ?string $note;

    /**
     * @param string|null             $outcomeText       null — the label by the outcome ("Добавлен", "Изменена", "Пропущен")
     * @param \DateTimeImmutable|null $sourcePublishedAt publication time at the source
     * @param string|null             $note              explanation of the AI service, shown as plain text
     * @param int|null                $attempts          requests to the AI service about this record, previous runs included
     * @param bool|null               $willRetry         whether a skipped record will be considered again
     * @param string|null             $check             code of the failed check of an AI answer
     * @param list<ItemChange>|null   $changes           "before → after" of a changed record or of a value entered by hand
     * @param list<CollectionWarning> $warnings
     */
    public function __construct(
        public ItemOutcome $outcome,
        public ?ItemReason $reason,
        ?string $title,
        ?string $subtitle,
        ?string $sourceUrl,
        public ?EntityRef $entity,
        ?string $outcomeText = null,
        public ?\DateTimeImmutable $sourcePublishedAt = null,
        ?string $note = null,
        public ?int $attempts = null,
        public ?bool $willRetry = null,
        public ?string $check = null,
        public ?array $changes = null,
        public array $warnings = [],
    ) {
        if ((ItemOutcome::Skipped === $outcome) !== (null !== $reason)) {
            throw new \InvalidArgumentException('A skipped item needs a reason, an added or changed one has none.');
        }

        if ((null !== $attempts && $attempts < 0) || (null !== $check && 1 !== preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $check))) {
            throw new \InvalidArgumentException('Invalid attempts or check of an item.');
        }

        $this->title = PlainText::cut($title, self::TEXT_MAX_LENGTH);
        $this->subtitle = PlainText::cut($subtitle, self::TEXT_MAX_LENGTH);
        $this->sourceUrl = self::url($sourceUrl);
        $this->outcomeText = PlainText::cut($outcomeText, self::TEXT_MAX_LENGTH) ?? $outcome->defaultText();
        $this->note = PlainText::cut($note, self::NOTE_MAX_LENGTH);
    }

    public static function added(?string $title, ?string $subtitle, ?string $sourceUrl, ?EntityRef $entity, ?string $outcomeText = null): self
    {
        return new self(ItemOutcome::Added, null, $title, $subtitle, $sourceUrl, $entity, $outcomeText);
    }

    public static function skipped(ItemReason $reason, ?string $title, ?string $subtitle, ?string $sourceUrl, ?EntityRef $entity = null, ?string $outcomeText = null, ?bool $willRetry = null): self
    {
        return new self(ItemOutcome::Skipped, $reason, $title, $subtitle, $sourceUrl, $entity, $outcomeText, willRetry: $willRetry);
    }

    private static function url(?string $value): ?string
    {
        if (null === $value || \strlen($value) > self::URL_MAX_LENGTH || 1 !== preg_match('~^https?://[^\s\x00-\x1F\x7F]+$~iD', $value)) {
            return null;
        }

        return $value;
    }
}
