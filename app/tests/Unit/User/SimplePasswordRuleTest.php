<?php

declare(strict_types=1);

namespace App\Tests\Unit\User;

use App\User\Domain\SimplePasswordRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * T-092, analyst document, sections 4.3–4.4: rules P-0 to P-3 and the check form.
 */
final class SimplePasswordRuleTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function simple(): iterable
    {
        $passwords = [
            // P-0: almost empty after removing whitespace.
            '        ', 'a       ', 'ab c    ',
            // P-1: a repeated fragment of 1–4 characters, the last repeat may be cut.
            'aaaaaaaa', '11111111', '12121212', 'abcabcab', 'qwerqwer', '12341234', '........', 'ABab abAB',
            // P-2: a run of one row, forward or backward.
            '12345678', '1234567890', '87654321', '23456789', '34567890', '09876543', 'abcdefgh', 'hgfedcba', 'абвгдеёж', 'жёедгвба',
            // P-3: the list, also with trailing digits.
            'password', 'password1', 'password2026', 'qwerty123', 'iloveyou', 'йцукенгш', 'lineage2', 'admin123', 'qwerty2024', 'пароль11',
            // The check form: case, whitespace, compatibility characters.
            'PASSWORD', 'PassWord', 'pass word', '1234 5678', '１２３４５６７８', "pass\u{00A0}word", 'ＡＢＣＤＥＦＧＨ',
        ];

        foreach ($passwords as $password) {
            yield $password => [$password];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notSimple(): iterable
    {
        foreach (['kotik-na-okne', 'Zx7!pLm2q', '12345678a!', 'pass1234', 'password-kotik', '1password', 'abcdefgz', '13579bdf', 'abcdeabc'] as $password) {
            yield $password => [$password];
        }
    }

    #[DataProvider('simple')]
    public function testSimplePassword(string $password): void
    {
        self::assertTrue(SimplePasswordRule::isSimple($password));
    }

    #[DataProvider('notSimple')]
    public function testPasswordThatIsNotSimple(string $password): void
    {
        self::assertFalse(SimplePasswordRule::isSimple($password));
    }
}
