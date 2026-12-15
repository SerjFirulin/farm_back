<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * One field of a changed record, "before → after" (contract of T-166, 3.3): what was changed, or for a value
 * entered by hand, what the card has and what the source says.
 */
final readonly class ItemChange
{
    public const int VALUE_MAX_LENGTH = 2000;

    public ?string $before;

    public ?string $after;

    public function __construct(
        public string $field,
        public string $label,
        ?string $before,
        ?string $after,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $field) || '' === $label) {
            throw new \InvalidArgumentException(\sprintf('Invalid changed field "%s".', $field));
        }

        $this->before = PlainText::cutLines($before, self::VALUE_MAX_LENGTH);
        $this->after = PlainText::cutLines($after, self::VALUE_MAX_LENGTH);
    }

    /**
     * @return array{field: string, label: string, before: ?string, after: ?string}
     */
    public function toArray(): array
    {
        return ['field' => $this->field, 'label' => $this->label, 'before' => $this->before, 'after' => $this->after];
    }

    /**
     * @param array{field: string, label: string, before: ?string, after: ?string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['field'], $data['label'], $data['before'], $data['after']);
    }
}
