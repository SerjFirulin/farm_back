<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Attribute;

use App\Catalog\Domain\Model\AttributeTemplate;
use App\Catalog\Domain\Model\AttributeType;

/**
 * Builds the display list of server characteristics from the current template,
 * so template changes are visible in the catalog without re-saving servers.
 *
 * @phpstan-type ResolvedAttribute array{
 *     key: string,
 *     type: string,
 *     label: array<string, string>,
 *     value: mixed,
 *     value_label?: array<string, string>|list<array<string, string>>,
 *     position: int,
 *     custom: bool
 * }
 */
final class ServerAttributeResolver
{
    /**
     * @return list<ResolvedAttribute> ordered by position, then key
     */
    public function resolve(?AttributeTemplate $template, ServerAttributes $attributes): array
    {
        $items = [];

        foreach ($template?->fields() ?? [] as $field) {
            if (!\array_key_exists($field->key, $attributes->values)) {
                continue;
            }

            // A value that no longer fits the changed template is not shown until the server is re-saved.
            $normalized = AttributeValueNormalizer::normalize($field->type, $attributes->values[$field->key], $field);

            if (\is_string($normalized)) {
                continue;
            }

            $item = [
                'key' => $field->key,
                'type' => $field->type->value,
                'label' => $field->label->toArray(),
                'value' => $normalized->value,
                'position' => $field->position,
                'custom' => false,
            ];

            if (AttributeType::Select === $field->type && \is_string($normalized->value)) {
                $item['value_label'] = $field->option($normalized->value)?->label->toArray() ?? [];
            }

            if (AttributeType::MultiSelect === $field->type && \is_array($normalized->value)) {
                $labels = [];

                foreach ($normalized->value as $value) {
                    $option = \is_string($value) ? $field->option($value) : null;

                    if (null !== $option) {
                        $labels[] = $option->label->toArray();
                    }
                }

                $item['value_label'] = $labels;
            }

            $items[] = $item;
        }

        foreach ($attributes->custom as $custom) {
            $items[] = $custom + ['custom' => true];
        }

        usort($items, static fn (array $a, array $b): int => [$a['position'], $a['key']] <=> [$b['position'], $b['key']]);

        return $items;
    }
}
