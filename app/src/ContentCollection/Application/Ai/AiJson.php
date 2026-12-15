<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

/**
 * The JSON object of an answer of the AI service (T-166, contract, 5.2): the text is the object itself or the object in one
 * "```json … ```" wrapper, nothing around it; at most 64 KB and 6 levels of nesting. Everything else is not an answer.
 * The values stay untrusted: the sections check every key.
 */
final class AiJson
{
    public const int MAX_BYTES = 64 * 1024;
    public const int MAX_NESTING = 6;

    /**
     * @return array<string, mixed>|null the object, null when the text is not one JSON object by these rules
     */
    public static function object(string $text): ?array
    {
        $json = trim($text);

        if (1 === preg_match('/^```(?:json)?[ \t]*\n(.*)\n[ \t]*```$/sD', $json, $match)) {
            $json = trim($match[1]);
        }

        if (\strlen($json) > self::MAX_BYTES || !str_starts_with($json, '{')) {
            return null;
        }

        // PHP counts the scalars inside the deepest container as one more level.
        $decoded = json_decode($json, true, self::MAX_NESTING + 1);

        return self::isObject($decoded) ? $decoded : null;
    }

    /**
     * A decoded JSON object with keys (an empty object or a list is not one).
     *
     * @phpstan-assert-if-true array<string, mixed> $value
     */
    public static function isObject(mixed $value): bool
    {
        return \is_array($value) && [] !== $value && !array_is_list($value);
    }

    /**
     * Whether the object has exactly these keys, no more and no fewer.
     *
     * @param array<string, mixed> $object
     * @param list<string>         $keys
     */
    public static function hasExactKeys(array $object, array $keys): bool
    {
        $actual = array_map('strval', array_keys($object));
        sort($actual);
        sort($keys);

        return $actual === $keys;
    }
}
