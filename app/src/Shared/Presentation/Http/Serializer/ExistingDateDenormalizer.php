<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Serializer;

use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Accepts the same date strings as the Symfony DateTimeNormalizer, but rejects a date that does not exist
 * (2026-13-01, 2026-02-31): PHP silently moves it to another date and only reports a parse warning.
 * Also rejects a time zone offset with hours above 23 or minutes above 59 (+03:60, +25:00): PHP parses it
 * without any warning and shifts the date by the whole value.
 * Enabled per property: #[Context(denormalizationContext: [ExistingDateDenormalizer::CONTEXT_KEY => true])].
 */
final class ExistingDateDenormalizer implements DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;

    public const string CONTEXT_KEY = 'app_existing_date';

    /** Numeric offset after the time of day: +03:00, +0300, +03. */
    private const string OFFSET_PATTERN = '/:\d{2}(?:\.\d+)?[+-](?<hours>\d{2})(?::?(?<minutes>\d{2}))?$/';

    private const int MAX_OFFSET_HOURS = 23;

    private const int MAX_OFFSET_MINUTES = 59;

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        unset($context[self::CONTEXT_KEY]);
        $date = $this->denormalizer->denormalize($data, $type, $format, $context);

        // DateTimeNormalizer returns the object of its last parse, so the warnings are those of this date.
        $warnings = \DateTimeImmutable::getLastErrors();

        if (false !== $warnings && $warnings['warning_count'] > 0) {
            throw $this->rejected('The date "%s" does not exist.', $data, $context);
        }

        if (\is_string($data) && !$this->hasExistingOffset($data)) {
            throw $this->rejected('The time zone offset of the date "%s" does not exist.', $data, $context);
        }

        return $date;
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return \DateTimeImmutable::class === $type && true === ($context[self::CONTEXT_KEY] ?? false);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [\DateTimeImmutable::class => false];
    }

    private function hasExistingOffset(string $date): bool
    {
        if (1 !== preg_match(self::OFFSET_PATTERN, $date, $offset)) {
            return true;
        }

        $hours = (int) $offset['hours'];
        $minutes = (int) ($offset['minutes'] ?? 0);

        return $hours <= self::MAX_OFFSET_HOURS && $minutes <= self::MAX_OFFSET_MINUTES;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function rejected(string $message, mixed $data, array $context): NotNormalizableValueException
    {
        $path = $context['deserialization_path'] ?? null;

        return NotNormalizableValueException::createForUnexpectedDataType(
            \sprintf($message, \is_string($data) ? $data : ''),
            $data,
            ['string'],
            \is_string($path) ? $path : null,
            true,
        );
    }
}
