<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Attribute;

use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeType;
use App\Shared\Domain\LocalizedText;

/**
 * Checks a raw value against an attribute type. Used both when a server is saved (errors are reported)
 * and when it is shown (values that no longer fit a changed template are skipped).
 */
final class AttributeValueNormalizer
{
    /**
     * @param AttributeField|null $field required for select types: provides the allowed options
     *
     * @return NormalizedValue|string the normalized value, or an error message
     */
    public static function normalize(AttributeType $type, mixed $raw, ?AttributeField $field): NormalizedValue|string
    {
        switch ($type) {
            case AttributeType::Text:
                $text = self::text($raw);

                return null === $text
                    ? 'Text value must be an object with translations, e.g. {"ru": "...", "en": "..."}.'
                    : new NormalizedValue($text->toArray());

            case AttributeType::Number:
                return \is_int($raw) || \is_float($raw) ? new NormalizedValue($raw) : 'Value must be a number.';

            case AttributeType::Boolean:
                return \is_bool($raw) ? new NormalizedValue($raw) : 'Value must be a boolean.';

            case AttributeType::Date:
                return \is_string($raw) && self::isDate($raw) ? new NormalizedValue($raw) : 'Value must be a date in the Y-m-d format.';

            case AttributeType::Select:
                $option = \is_string($raw) ? $field?->option($raw) : null;

                return null === $option ? 'Value must be one of the template options.' : new NormalizedValue($option->value);

            case AttributeType::MultiSelect:
                if (!\is_array($raw) || !array_is_list($raw)) {
                    return 'Value must be a list of template options.';
                }

                $selected = [];

                foreach ($raw as $rawOption) {
                    $option = \is_string($rawOption) ? $field?->option($rawOption) : null;

                    if (null === $option || \in_array($option->value, $selected, true)) {
                        return 'Value must be a list of distinct template options.';
                    }

                    $selected[] = $option->value;
                }

                return new NormalizedValue($selected);
        }
    }

    private static function text(mixed $raw): ?LocalizedText
    {
        if (!\is_array($raw)) {
            return null;
        }

        try {
            return new LocalizedText($raw);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $date && $date->format('Y-m-d') === $value;
    }
}
