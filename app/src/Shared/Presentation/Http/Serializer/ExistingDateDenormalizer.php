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
 * Also rejects a numeric time zone offset with hours above 23 or minutes above 59 in any form PHP reads
 * (+03:60, +25:00, +3:60, " +25:00", GMT+25:00, +25:00:00): PHP parses it without any warning and shifts
 * the date by the whole value. A numeric offset with seconds (+03:00:60, +03:00:00, +030000) is rejected too:
 * it is outside the RFC 3339 grammar ±hh:mm, and PHP adds the seconds to the offset silently (T-147).
 * Enabled per property: #[Context(denormalizationContext: [ExistingDateDenormalizer::CONTEXT_KEY => true])].
 * A rejected date, and a filled string that cannot be read as a date at all (abc, 2026-13-01), is reported with
 * the expected type EXPECTED_TYPE, so the API error names the date problem instead of the type of the value
 * (T-151, see ApiExceptionSubscriber).
 */
final class ExistingDateDenormalizer implements DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;

    public const string CONTEXT_KEY = 'app_existing_date';

    public const string EXPECTED_TYPE = 'existing ISO 8601 date-time';

    /** Name of a time zone given as a numeric offset (+04:00), not as Z, an abbreviation or a region. */
    private const string NUMERIC_TIME_ZONE_PATTERN = '/^[+-]\d/';

    private const string OFFSET_PATTERN = '/(?<sign>[+-])(?<offset>[\d:]+)/';

    private const int MAX_OFFSET_HOURS = 23;

    private const int MAX_OFFSET_MINUTES = 59;

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        unset($context[self::CONTEXT_KEY]);

        try {
            $date = $this->denormalizer->denormalize($data, $type, $format, $context);
        } catch (NotNormalizableValueException $exception) {
            if ($this->isFilledString($data)) {
                throw $this->rejected('The text "%s" cannot be read as a date.', $data, $context, $exception);
            }

            throw $exception;
        }

        if ($this->hasParseWarnings($data)) {
            throw $this->rejected('The date "%s" does not exist.', $data, $context);
        }

        if ($date instanceof \DateTimeImmutable && \is_string($data) && !$this->hasExistingOffset($data, $date)) {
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

    /**
     * A date matching the default format Y-m-d\TH:i:sP is read by createFromFormat, and the warnings of that parse
     * are still the last ones. Any other date (fractions of a second, no offset) is read by the loose constructor.
     * Without an explicit datetime_format DateTimeNormalizer then triggers a deprecation, and outside the tests its
     * log record creates a date of its own and resets the last warnings (T-148). The loose parser is the one of
     * date_parse, so its warnings are read again from the text, where nothing in between can reset them.
     */
    private function hasParseWarnings(mixed $data): bool
    {
        $warnings = \DateTimeImmutable::getLastErrors();

        if (false !== $warnings && $warnings['warning_count'] > 0) {
            return true;
        }

        return \is_string($data) && date_parse($data)['warning_count'] > 0;
    }

    /**
     * PHP keeps only the total of a numeric offset (+03:60 becomes +04:00), so its hours and minutes are read
     * from the text. The reading counts only when its total equals the offset PHP applied; otherwise the offset
     * cannot be confirmed and the date is rejected. An offset with written seconds, even zero ones, is rejected.
     */
    private function hasExistingOffset(string $data, \DateTimeImmutable $date): bool
    {
        if (1 !== preg_match(self::NUMERIC_TIME_ZONE_PATTERN, $date->getTimezone()->getName())) {
            return true;
        }

        $offset = $this->writtenOffset($data);

        if (null === $offset) {
            return false;
        }

        [$sign, $hours, $minutes, $seconds] = $offset;

        if (null !== $seconds || $sign * ($hours * 3600 + $minutes * 60) !== $date->getOffset()) {
            return false;
        }

        return $hours <= self::MAX_OFFSET_HOURS && $minutes <= self::MAX_OFFSET_MINUTES;
    }

    /**
     * The last numeric offset of the text in the forms PHP reads: +3, +03, +300, +0300, +030000, +3:00, +03:00:00.
     *
     * @return array{int, int, int, int|null}|null sign, hours, minutes, seconds (null when not written)
     */
    private function writtenOffset(string $data): ?array
    {
        preg_match_all(self::OFFSET_PATTERN, $data, $matches, \PREG_SET_ORDER);
        $last = array_pop($matches);

        if (null === $last) {
            return null;
        }

        $text = $last['offset'];
        $fields = match (true) {
            str_contains($text, ':') => explode(':', $text),
            \strlen($text) <= 2 => [$text],
            3 === \strlen($text) => [substr($text, 0, 1), substr($text, 1)],
            4 === \strlen($text), 6 === \strlen($text) => str_split($text, 2),
            default => [],
        };

        if ([] === $fields || \count($fields) > 3 || \in_array('', $fields, true)) {
            return null;
        }

        $sign = '-' === $last['sign'] ? -1 : 1;

        return [$sign, (int) $fields[0], (int) ($fields[1] ?? 0), isset($fields[2]) ? (int) $fields[2] : null];
    }

    /**
     * Null, an empty or blank string and a value that is not a string keep the type error of the serializer:
     * the administration form shows its own hint for an empty date (T-151).
     */
    private function isFilledString(mixed $data): bool
    {
        return \is_string($data) && '' !== trim($data);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function rejected(string $message, mixed $data, array $context, ?\Throwable $previous = null): NotNormalizableValueException
    {
        $path = $context['deserialization_path'] ?? null;

        return NotNormalizableValueException::createForUnexpectedDataType(
            \sprintf($message, \is_string($data) ? $data : ''),
            $data,
            [self::EXPECTED_TYPE],
            \is_string($path) ? $path : null,
            true,
            0,
            $previous,
        );
    }
}
