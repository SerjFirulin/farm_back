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
 * Enabled per property: #[Context(denormalizationContext: [ExistingDateDenormalizer::CONTEXT_KEY => true])].
 */
final class ExistingDateDenormalizer implements DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;

    public const string CONTEXT_KEY = 'app_existing_date';

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        unset($context[self::CONTEXT_KEY]);
        $date = $this->denormalizer->denormalize($data, $type, $format, $context);

        // DateTimeNormalizer returns the object of its last parse, so the warnings are those of this date.
        $warnings = \DateTimeImmutable::getLastErrors();

        if (false !== $warnings && $warnings['warning_count'] > 0) {
            $path = $context['deserialization_path'] ?? null;
            $message = \sprintf('The date "%s" does not exist.', \is_string($data) ? $data : '');

            throw NotNormalizableValueException::createForUnexpectedDataType($message, $data, ['string'], \is_string($path) ? $path : null, true);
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
}
