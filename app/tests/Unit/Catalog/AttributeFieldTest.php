<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog;

use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeOption;
use App\Catalog\Domain\Model\AttributeType;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

final class AttributeFieldTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'starts with digit' => ['1rates'];
        yield 'starts with underscore' => ['_rates'];
        yield 'uppercase' => ['Rates'];
        yield 'dash' => ['max-online'];
        yield 'space' => ['max online'];
        yield 'cyrillic' => ['рейты'];
        yield 'too long' => [str_repeat('a', 65)];
    }

    public function testRejectsInvalidKey(): void
    {
        foreach (self::invalidKeys() as $case => $arguments) {
            try {
                $this->checkRejectsInvalidKey(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkRejectsInvalidKey(string $key): void
    {
        $this->assertViolation('invalid_attribute_key', fn () => $this->text($key));
    }

    public function testAcceptsKeyOfMaximumLength(): void
    {
        self::assertSame(str_repeat('a', 64), $this->text(str_repeat('a', 64))->key);
        self::assertSame('a1_b2', $this->text('a1_b2')->key);
    }

    public function testRejectsNegativePositionButAcceptsZero(): void
    {
        self::assertSame(0, $this->text('rates', 0)->position);

        $this->assertViolation('invalid_position', fn () => $this->text('rates', -1));
    }

    public function testSelectTypesRequireOptions(): void
    {
        foreach ([AttributeType::Select, AttributeType::MultiSelect] as $type) {
            try {
                new AttributeField('mode', $type, $this->label(), false, false, 1, []);
                self::fail('Expected a violation for '.$type->value);
            } catch (DomainRuleViolation $violation) {
                self::assertSame('attribute_options_required', $violation->errorCode);
            }
        }
    }

    public function testOtherTypesForbidOptions(): void
    {
        foreach ([AttributeType::Text, AttributeType::Number, AttributeType::Boolean, AttributeType::Date] as $type) {
            try {
                new AttributeField('mode', $type, $this->label(), false, false, 1, [$this->option('pvp')]);
                self::fail('Expected a violation for '.$type->value);
            } catch (DomainRuleViolation $violation) {
                self::assertSame('attribute_options_not_allowed', $violation->errorCode);
            }
        }
    }

    public function testRejectsDuplicateOptionValues(): void
    {
        $this->assertViolation('duplicate_attribute_option', fn () => new AttributeField('mode', AttributeType::Select, $this->label(), false, false, 1, [$this->option('pvp'), $this->option('pvp')]));
    }

    public function testOnlySelectsAndBooleansCanBeFilters(): void
    {
        self::assertTrue((new AttributeField('mode', AttributeType::Select, $this->label(), false, true, 1, [$this->option('pvp')]))->filterable);
        self::assertTrue((new AttributeField('mode', AttributeType::MultiSelect, $this->label(), false, true, 1, [$this->option('pvp')]))->filterable);
        self::assertTrue((new AttributeField('beta', AttributeType::Boolean, $this->label(), false, true, 1, []))->filterable);

        foreach ([AttributeType::Text, AttributeType::Number, AttributeType::Date] as $type) {
            try {
                new AttributeField('rates', $type, $this->label(), false, true, 1, []);
                self::fail('Expected a violation for '.$type->value);
            } catch (DomainRuleViolation $violation) {
                self::assertSame('attribute_not_filterable', $violation->errorCode);
            }
        }
    }

    public function testFindsOptionByExactValue(): void
    {
        $field = new AttributeField('mode', AttributeType::Select, $this->label(), true, true, 1, [$this->option('pvp'), $this->option('pve')]);

        self::assertSame('pve', $field->option('pve')?->value);
        self::assertNull($field->option('PVE'));
        self::assertNull($field->option('other'));
    }

    public function testArrayRoundTripKeepsEveryProperty(): void
    {
        $field = new AttributeField('mode', AttributeType::MultiSelect, new LocalizedText(['ru' => 'Режим', 'en' => 'Mode']), true, true, 3, [
            new AttributeOption('pvp', new LocalizedText(['ru' => 'PvP', 'en' => 'PvP'])),
            new AttributeOption('pve', new LocalizedText(['ru' => 'PvE'])),
        ]);

        $data = $field->toArray();
        self::assertSame('multi_select', $data['type']);
        self::assertSame(['ru' => 'Режим', 'en' => 'Mode'], $data['label']);
        self::assertSame(['pvp', 'pve'], array_column($data['options'], 'value'));

        self::assertEquals($field, AttributeField::fromArray($data));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidOptionValues(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['PvP'];
        yield 'space' => ['high five'];
        yield 'double dash' => ['high--five'];
        yield 'leading dash' => ['-high'];
        yield 'trailing underscore' => ['high_'];
        yield 'dot' => ['x1.5'];
    }

    public function testRejectsInvalidOptionValue(): void
    {
        foreach (self::invalidOptionValues() as $case => $arguments) {
            try {
                $this->checkRejectsInvalidOptionValue(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkRejectsInvalidOptionValue(string $value): void
    {
        $this->assertViolation('invalid_attribute_option', fn () => $this->option($value));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validOptionValues(): iterable
    {
        yield 'word' => ['pvp'];
        yield 'digits only' => ['100'];
        yield 'with dash' => ['high-five'];
        yield 'with underscore' => ['high_five'];
        yield 'mixed' => ['x5-pvp_2'];
    }

    public function testAcceptsValidOptionValue(): void
    {
        foreach (self::validOptionValues() as $case => $arguments) {
            try {
                $this->checkAcceptsValidOptionValue(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkAcceptsValidOptionValue(string $value): void
    {
        self::assertSame($value, $this->option($value)->value);
    }

    private function text(string $key, int $position = 1): AttributeField
    {
        return new AttributeField($key, AttributeType::Text, $this->label(), false, false, $position, []);
    }

    private function option(string $value): AttributeOption
    {
        return new AttributeOption($value, new LocalizedText(['ru' => 'Вариант']));
    }

    private function label(): LocalizedText
    {
        return new LocalizedText(['ru' => 'Поле']);
    }

    private function assertViolation(string $code, callable $action): void
    {
        try {
            $action();
        } catch (DomainRuleViolation $violation) {
            self::assertSame($code, $violation->errorCode);

            return;
        }

        self::fail('Expected a violation with code '.$code);
    }
}
