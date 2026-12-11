<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * @phpstan-type AttributeFieldData array{
 *     key: string,
 *     type: string,
 *     label: array<string, string>,
 *     required: bool,
 *     filterable: bool,
 *     position: int,
 *     options: list<array{value: string, label: array<string, string>}>
 * }
 */
final readonly class AttributeField
{
    public const string KEY_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/D';

    /**
     * @param list<AttributeOption> $options
     */
    public function __construct(
        public string $key,
        public AttributeType $type,
        public LocalizedText $label,
        public bool $required,
        public bool $filterable,
        public int $position,
        public array $options,
    ) {
        if (1 !== preg_match(self::KEY_PATTERN, $key)) {
            throw new DomainRuleViolation('invalid_attribute_key', \sprintf('Attribute key "%s" must start with a latin letter and contain only lowercase letters, digits and "_" (max 64).', $key));
        }

        if ($position < 0) {
            throw new DomainRuleViolation('invalid_position', \sprintf('Position of attribute "%s" must not be negative.', $key));
        }

        if ($type->hasOptions() && [] === $options) {
            throw new DomainRuleViolation('attribute_options_required', \sprintf('Attribute "%s" of type "%s" requires options.', $key, $type->value));
        }

        if (!$type->hasOptions() && [] !== $options) {
            throw new DomainRuleViolation('attribute_options_not_allowed', \sprintf('Attribute "%s" of type "%s" cannot have options.', $key, $type->value));
        }

        $values = array_map(static fn (AttributeOption $option): string => $option->value, $options);

        if (\count($values) !== \count(array_unique($values))) {
            throw new DomainRuleViolation('duplicate_attribute_option', \sprintf('Attribute "%s" has duplicate option values.', $key));
        }

        if ($filterable && !$type->supportsFilter()) {
            throw new DomainRuleViolation('attribute_not_filterable', \sprintf('Attribute "%s" of type "%s" cannot be used as a filter.', $key, $type->value));
        }
    }

    public function option(string $value): ?AttributeOption
    {
        foreach ($this->options as $option) {
            if ($option->value === $value) {
                return $option;
            }
        }

        return null;
    }

    /**
     * @return AttributeFieldData
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'type' => $this->type->value,
            'label' => $this->label->toArray(),
            'required' => $this->required,
            'filterable' => $this->filterable,
            'position' => $this->position,
            'options' => array_map(static fn (AttributeOption $option): array => $option->toArray(), $this->options),
        ];
    }

    /**
     * @param AttributeFieldData $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['key'],
            AttributeType::from($data['type']),
            new LocalizedText($data['label']),
            $data['required'],
            $data['filterable'],
            $data['position'],
            array_map(AttributeOption::fromArray(...), $data['options']),
        );
    }
}
