<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Attribute;

use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeTemplate;
use App\Shared\Domain\Exception\DomainRuleViolation;

/**
 * Validates administrator input against the server template.
 *
 * @phpstan-import-type CustomAttributeData from ServerAttributes
 */
final class ServerAttributesBuilder
{
    /**
     * @param list<AttributeValueInput>  $values       values of template fields
     * @param list<CustomAttributeInput> $customValues server-specific characteristics
     *
     * @throws DomainRuleViolation
     */
    public function build(?AttributeTemplate $template, array $values, array $customValues): ServerAttributes
    {
        /** @var array<string, string> $errors attribute key => error */
        $errors = [];
        /** @var array<string, AttributeField> $fields */
        $fields = [];

        foreach ($template?->fields() ?? [] as $field) {
            $fields[$field->key] = $field;
        }

        /** @var array<string, mixed> $rawByKey */
        $rawByKey = [];

        foreach ($values as $value) {
            if (\array_key_exists($value->key, $rawByKey)) {
                $errors[$value->key] = 'Attribute is given more than once.';
            } elseif (!\array_key_exists($value->key, $fields)) {
                $errors[$value->key] = null === $template
                    ? 'Server has no template, use custom attributes.'
                    : 'Attribute is not defined in the template.';
            }

            $rawByKey[$value->key] = $value->value;
        }

        /** @var array<string, mixed> $normalizedValues */
        $normalizedValues = [];

        foreach ($fields as $key => $field) {
            $raw = $rawByKey[$key] ?? null;

            if (null === $raw || [] === $raw) {
                if ($field->required) {
                    $errors[$key] = 'Attribute is required.';
                }

                continue;
            }

            $normalized = AttributeValueNormalizer::normalize($field->type, $raw, $field);

            if (\is_string($normalized)) {
                $errors[$key] = $normalized;

                continue;
            }

            $normalizedValues[$key] = $normalized->value;
        }

        /** @var list<CustomAttributeData> $custom */
        $custom = [];
        /** @var array<string, true> $customKeys */
        $customKeys = [];

        foreach ($customValues as $input) {
            $error = match (true) {
                \array_key_exists($input->key, $fields) => 'Custom attribute key is already used by the template.',
                \array_key_exists($input->key, $customKeys) => 'Custom attribute key is given more than once.',
                1 !== preg_match(AttributeField::KEY_PATTERN, $input->key) => 'Key must start with a latin letter and contain only lowercase letters, digits and "_" (max 64).',
                $input->type->hasOptions() => 'Custom attributes cannot be of a select type.',
                $input->position < 0 => 'Position must not be negative.',
                default => null,
            };

            $customKeys[$input->key] = true;
            $normalized = $error ?? AttributeValueNormalizer::normalize($input->type, $input->value, null);

            if (\is_string($normalized)) {
                $errors[$input->key] = $normalized;

                continue;
            }

            $custom[] = [
                'key' => $input->key,
                'type' => $input->type->value,
                'label' => $input->label->toArray(),
                'value' => $normalized->value,
                'position' => $input->position,
            ];
        }

        if ([] !== $errors) {
            $violations = [];

            foreach ($errors as $key => $message) {
                $violations[] = ['field' => 'attributes.'.$key, 'message' => $message];
            }

            throw new DomainRuleViolation('invalid_attributes', 'Server attributes are invalid.', $violations);
        }

        return new ServerAttributes($normalizedValues, $custom);
    }
}
