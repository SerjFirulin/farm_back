<?php

declare(strict_types=1);

namespace App\User\Domain;

/**
 * An easily guessed password of a site user (T-092, analyst document, section 4.3): rejected for a new password only,
 * existing passwords keep working. The password is compared in a check form: NFKC, lowercase, without whitespace;
 * the stored password itself is not changed.
 */
final class SimplePasswordRule
{
    private const int MIN_CHECKED_LENGTH = 4;

    private const int MAX_FRAGMENT_LENGTH = 4;

    private const int MIN_SEQUENCE_LENGTH = 4;

    /** After 9 a sequence may go on with 0. */
    private const array SEQUENCE_ROWS = [
        '01234567890',
        'abcdefghijklmnopqrstuvwxyz',
        'абвгдеёжзийклмнопрстуфхцчшщъыьэюя',
    ];

    /** Entries in the check form. Variants with trailing digits match without their own entry. */
    private const array COMMON_PASSWORDS = [
        'password', 'passw0rd', 'p@ssw0rd', 'qwerty', 'qwertyui', 'qwertyuiop', 'qwe123qwe', '1q2w3e4r', '1q2w3e4r5t',
        '1qaz2wsx', 'zaq12wsx', 'asdfghjk', 'asdfghjkl', 'zxcvbnm', 'zxcvbnm1', 'iloveyou', 'sunshine', 'princess',
        'football', 'baseball', 'superman', 'starwars', 'whatever', 'welcome', 'letmein', 'trustno1', 'monkey', 'dragon',
        'master', 'shadow', 'michael', 'abc123', 'admin', 'administrator', 'login', 'secret', 'changeme', 'default',
        'lineage', 'lineageii', 'gameserver', 'пароль', 'йцукенгш', 'йцукенгшщз', 'gfhjkm', 'qazwsxedc', '123qwe', 'qwe123',
    ];

    public static function isSimple(#[\SensitiveParameter] string $password): bool
    {
        $checked = self::checkForm($password);

        return mb_strlen($checked) < self::MIN_CHECKED_LENGTH
            || self::isRepeatedFragment($checked)
            || self::isSequence($checked)
            || self::isCommon($checked);
    }

    private static function checkForm(#[\SensitiveParameter] string $password): string
    {
        // Fails only for invalid UTF-8, which a decoded JSON body cannot contain.
        $normalized = \Normalizer::normalize($password, \Normalizer::FORM_KC);
        $compatible = \is_string($normalized) ? $normalized : $password;

        return (string) preg_replace('/[\s\p{Z}]+/u', '', mb_strtolower($compatible));
    }

    /**
     * The whole string repeats a fragment of 1 to 4 characters at least twice, the last repeat may be cut: 12121212, abcabcab.
     */
    private static function isRepeatedFragment(#[\SensitiveParameter] string $checked): bool
    {
        $length = mb_strlen($checked);

        for ($fragmentLength = 1; $fragmentLength <= self::MAX_FRAGMENT_LENGTH && 2 * $fragmentLength <= $length; ++$fragmentLength) {
            $fragment = mb_substr($checked, 0, $fragmentLength);
            $repeated = mb_substr(str_repeat($fragment, intdiv($length, $fragmentLength) + 1), 0, $length);

            if ($repeated === $checked) {
                return true;
            }
        }

        return false;
    }

    /**
     * The whole string is a run of one row, forward or backward: 12345678, 87654321, abcdefgh.
     */
    private static function isSequence(#[\SensitiveParameter] string $checked): bool
    {
        if (mb_strlen($checked) < self::MIN_SEQUENCE_LENGTH) {
            return false;
        }

        foreach (self::SEQUENCE_ROWS as $row) {
            $backward = implode('', array_reverse(mb_str_split($row)));

            if (str_contains($row, $checked) || str_contains($backward, $checked)) {
                return true;
            }
        }

        return false;
    }

    private static function isCommon(#[\SensitiveParameter] string $checked): bool
    {
        $withoutTrailingDigits = (string) preg_replace('/[0-9]+$/', '', $checked);

        return \in_array($checked, self::COMMON_PASSWORDS, true)
            || \in_array($withoutTrailingDigits, self::COMMON_PASSWORDS, true);
    }
}
