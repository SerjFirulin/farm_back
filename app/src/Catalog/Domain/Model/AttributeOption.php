<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * A choice of a select attribute: a language-independent value and its translated label.
 */
final readonly class AttributeOption
{
    /** The value format without delimiters, anchors and modifiers, as in the HTML and OpenAPI "pattern". */
    public const string VALUE_FORMAT = '[a-z0-9]+(?:[-_][a-z0-9]+)*';
    public const string VALUE_PATTERN = '/^'.self::VALUE_FORMAT.'$/D';

    public function __construct(
        public string $value,
        public LocalizedText $label,
    ) {
        if (1 !== preg_match(self::VALUE_PATTERN, $value)) {
            throw new DomainRuleViolation('invalid_attribute_option', \sprintf('Option value "%s" may contain only lowercase latin letters, digits, "-" and "_".', $value));
        }
    }

    /**
     * @return array{value: string, label: array<string, string>}
     */
    public function toArray(): array
    {
        return ['value' => $this->value, 'label' => $this->label->toArray()];
    }

    /**
     * @param array{value: string, label: array<string, string>} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['value'], new LocalizedText($data['label']));
    }
}
