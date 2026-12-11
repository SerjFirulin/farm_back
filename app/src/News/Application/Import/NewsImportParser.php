<?php

declare(strict_types=1);

namespace App\News\Application\Import;

use App\News\Domain\Model\NewsContent;
use App\News\Domain\Model\NewsSeo;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\Locale;
use App\Shared\Domain\LocalizedText;
use Psr\Clock\ClockInterface;

/**
 * Checks the decoded news data file against the contract of "app:news:import". Collects every error with the number and key of the record.
 */
final readonly class NewsImportParser
{
    private const string KEY_PATTERN = '/^[a-z0-9-]{1,100}$/D';
    private const int URL_MAX_LENGTH = 2048;
    private const int CONTENT_MAX_LENGTH = 100000;
    private const int LONG_META_MAX_LENGTH = 500;
    private const int TITLE_META_MAX_LENGTH = 255;

    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array{entries: list<NewsImportEntry>, errors: list<string>}
     */
    public function parse(mixed $decoded): array
    {
        if (!\is_array($decoded) || !\is_array($decoded['news'] ?? null) || !array_is_list($decoded['news'])) {
            return ['entries' => [], 'errors' => ['File: the root must be an object with the "news" list.']];
        }

        $entries = [];
        $errors = [];
        $keys = [];

        foreach ($decoded['news'] as $index => $record) {
            $number = $index + 1;

            if (!\is_array($record)) {
                $errors[] = \sprintf('Record %d: must be an object.', $number);

                continue;
            }

            $key = $record['key'] ?? null;
            $label = \sprintf('Record %d (%s)', $number, \is_string($key) ? $key : 'no key');
            $recordErrors = [];
            $entry = $this->entry($record, $recordErrors);

            if (null !== $entry) {
                if (isset($keys[$entry->key])) {
                    $recordErrors[] = \sprintf('key "%s" is already used by record %d', $entry->key, $keys[$entry->key]);
                }

                $keys[$entry->key] ??= $number;
            }

            foreach ($recordErrors as $error) {
                $errors[] = \sprintf('%s: %s.', $label, $error);
            }

            if (null !== $entry && [] === $recordErrors) {
                $entries[] = $entry;
            }
        }

        return ['entries' => [] === $errors ? $entries : [], 'errors' => $errors];
    }

    /**
     * @param array<array-key, mixed> $record
     * @param list<string>            $errors
     */
    private function entry(array $record, array &$errors): ?NewsImportEntry
    {
        $key = $record['key'] ?? null;

        if (!\is_string($key) || 1 !== preg_match(self::KEY_PATTERN, $key)) {
            $errors[] = 'key is required: 1-100 characters a-z, 0-9 and "-"';
            $key = null;
        }

        $publishedAt = $this->publishedAt($record['published_at'] ?? null, $errors);
        $gameSlug = $this->optionalString($record, 'game', 100, $errors);
        $sourceUrl = $this->sourceUrl($record['source_url'] ?? null, $errors);

        $title = $this->texts($record, 'title', true, 255, $errors);
        $content = $this->texts($record, 'content', true, self::CONTENT_MAX_LENGTH, $errors);
        $shortDescription = $this->texts($record, 'short_description', false, 1000, $errors);
        $metaTitle = $this->texts($record, 'meta_title', false, self::TITLE_META_MAX_LENGTH, $errors);
        $metaDescription = $this->texts($record, 'meta_description', false, self::LONG_META_MAX_LENGTH, $errors);
        $metaKeywords = $this->texts($record, 'meta_keywords', false, self::LONG_META_MAX_LENGTH, $errors);

        if ([] !== $errors || null === $key || null === $publishedAt || null === $title || null === $content) {
            return null;
        }

        try {
            return new NewsImportEntry($key, $publishedAt, $gameSlug, $sourceUrl, new NewsContent($title, $shortDescription, $content), new NewsSeo($metaTitle, $metaDescription, $metaKeywords));
        } catch (DomainRuleViolation $violation) {
            $errors[] = $violation->getMessage();

            return null;
        }
    }

    /**
     * @param list<string> $errors
     */
    private function publishedAt(mixed $value, array &$errors): ?\DateTimeImmutable
    {
        $utc = new \DateTimeZone('UTC');
        $date = null;

        if (\is_string($value) && 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value.' 12:00:00', $utc);
        } elseif (\is_string($value)) {
            $date = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $value);
        }

        $warnings = \DateTimeImmutable::getLastErrors();

        if (false === $date || null === $date || (false !== $warnings && ($warnings['warning_count'] > 0 || $warnings['error_count'] > 0))) {
            $errors[] = 'published_at is required: ISO 8601 with a time zone or YYYY-MM-DD';

            return null;
        }

        $date = $date->setTimezone($utc);

        if ($date > $this->clock->now()) {
            $errors[] = 'published_at must not be in the future';

            return null;
        }

        return $date;
    }

    /**
     * @param array<array-key, mixed> $record
     * @param list<string>            $errors
     */
    private function optionalString(array $record, string $field, int $maxLength, array &$errors): ?string
    {
        $value = $record[$field] ?? null;

        if (null === $value) {
            return null;
        }

        if (!\is_string($value) || '' === trim($value) || mb_strlen($value) > $maxLength) {
            $errors[] = \sprintf('%s must be a non-empty string up to %d characters or null', $field, $maxLength);

            return null;
        }

        return trim($value);
    }

    /**
     * @param list<string> $errors
     */
    private function sourceUrl(mixed $value, array &$errors): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }

        $scheme = \is_string($value) ? parse_url($value, \PHP_URL_SCHEME) : null;

        if (!\is_string($value) || mb_strlen($value) > self::URL_MAX_LENGTH || !\in_array($scheme, ['http', 'https'], true) || false === filter_var($value, \FILTER_VALIDATE_URL)) {
            $errors[] = 'source_url must be an http or https URL up to 2048 characters';

            return null;
        }

        return $value;
    }

    /**
     * Both languages are required for the title and the text of a loaded news (SEO requirement of T-062).
     *
     * @param array<array-key, mixed> $record
     * @param list<string>            $errors
     */
    private function texts(array $record, string $field, bool $required, int $maxLength, array &$errors): ?LocalizedText
    {
        $value = $record[$field] ?? null;

        if (null === $value) {
            if ($required) {
                $errors[] = \sprintf('%s.ru and %s.en are required', $field, $field);
            }

            return null;
        }

        if (!\is_array($value)) {
            $errors[] = \sprintf('%s must be an object {"ru": "...", "en": "..."}', $field);

            return null;
        }

        $texts = [];
        $valid = true;

        foreach (Locale::cases() as $locale) {
            $text = $value[$locale->value] ?? null;

            if (null === $text && !$required) {
                continue;
            }

            if (!\is_string($text) || '' === trim($text)) {
                $errors[] = \sprintf('%s.%s is required', $field, $locale->value);
                $valid = false;

                continue;
            }

            if (mb_strlen(trim($text)) > $maxLength || str_contains($text, "\0")) {
                $errors[] = \sprintf('%s.%s is longer than %d characters or has a null character', $field, $locale->value, $maxLength);
                $valid = false;

                continue;
            }

            $texts[$locale->value] = $text;
        }

        if (!$valid) {
            return null;
        }

        return [] === $texts ? null : new LocalizedText($texts);
    }
}
