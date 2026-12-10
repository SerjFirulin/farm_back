<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Text translated into one or more supported locales.
 */
final readonly class LocalizedText
{
    /** @var array<string, string> locale code => text, in Locale::cases() order */
    private array $values;

    /**
     * @param array<array-key, mixed> $values locale code => text
     */
    public function __construct(array $values)
    {
        $normalized = [];

        foreach (Locale::cases() as $locale) {
            if (!\array_key_exists($locale->value, $values) || null === $values[$locale->value]) {
                continue;
            }

            $text = $values[$locale->value];

            if (!\is_string($text) || '' === trim($text)) {
                throw new \InvalidArgumentException(\sprintf('Translation "%s" must be a non-empty string.', $locale->value));
            }

            $normalized[$locale->value] = trim($text);
        }

        $unknown = array_diff(array_map('strval', array_keys($values)), array_map(static fn (Locale $locale): string => $locale->value, Locale::cases()));

        if ([] !== $unknown) {
            throw new \InvalidArgumentException(\sprintf('Unsupported locales: %s.', implode(', ', $unknown)));
        }

        if ([] === $normalized) {
            throw new \InvalidArgumentException('At least one translation is required.');
        }

        $this->values = $normalized;
    }

    /**
     * For texts where every language may be empty: blank translations are dropped.
     *
     * @param array<string, string|null> $values locale code => text
     *
     * @return self|null null when no translation is left
     */
    public static function fromOptional(array $values): ?self
    {
        $filled = [];

        foreach ($values as $locale => $text) {
            $trimmed = mb_trim($text ?? '');

            if ('' !== $trimmed) {
                $filled[$locale] = $trimmed;
            }
        }

        return [] === $filled ? null : new self($filled);
    }

    public function in(Locale $locale): ?string
    {
        return $this->values[$locale->value] ?? null;
    }

    /**
     * Text in the preferred locale, otherwise in the fallback (main) locale, otherwise any available translation.
     */
    public function resolve(Locale $preferred, Locale $fallback): string
    {
        return $this->values[$preferred->value]
            ?? $this->values[$fallback->value]
            ?? array_values($this->values)[0];
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return $this->values;
    }
}
