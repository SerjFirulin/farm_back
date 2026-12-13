<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog;

use App\Catalog\Domain\Attribute\AttributeValueNormalizer;
use App\Catalog\Domain\Attribute\NormalizedValue;
use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeOption;
use App\Catalog\Domain\Model\AttributeType;
use App\Shared\Domain\LocalizedText;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

final class AttributeValueNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{AttributeType, mixed, mixed}>
     */
    public static function acceptedValues(): iterable
    {
        yield 'text' => [AttributeType::Text, ['en' => ' x5 ', 'ru' => 'х5'], ['ru' => 'х5', 'en' => 'x5']];
        yield 'integer' => [AttributeType::Number, 5, 5];
        yield 'float' => [AttributeType::Number, 1.5, 1.5];
        yield 'zero' => [AttributeType::Number, 0, 0];
        yield 'true' => [AttributeType::Boolean, true, true];
        yield 'false' => [AttributeType::Boolean, false, false];
        yield 'date' => [AttributeType::Date, '2026-02-28', '2026-02-28'];
        yield 'leap day' => [AttributeType::Date, '2028-02-29', '2028-02-29'];
        yield 'select' => [AttributeType::Select, 'pvp', 'pvp'];
        yield 'multi select' => [AttributeType::MultiSelect, ['pve', 'pvp'], ['pve', 'pvp']];
        yield 'empty multi select list' => [AttributeType::MultiSelect, [], []];
    }

    public function testAcceptsValueOfItsType(): void
    {
        foreach (self::acceptedValues() as $case => $arguments) {
            try {
                $this->checkAcceptsValueOfItsType(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkAcceptsValueOfItsType(AttributeType $type, mixed $raw, mixed $expected): void
    {
        $result = AttributeValueNormalizer::normalize($type, $raw, $this->field($type));

        self::assertInstanceOf(NormalizedValue::class, $result);
        self::assertSame($expected, $result->value);
    }

    /**
     * @return iterable<string, array{AttributeType, mixed}>
     */
    public static function rejectedValues(): iterable
    {
        yield 'text as string' => [AttributeType::Text, 'x5'];
        yield 'text without Russian or English' => [AttributeType::Text, ['de' => 'x5']];
        yield 'text with empty translation' => [AttributeType::Text, ['ru' => ' ']];
        yield 'text with non-string translation' => [AttributeType::Text, ['ru' => 5]];
        yield 'empty text object' => [AttributeType::Text, []];
        yield 'number as string' => [AttributeType::Number, '5'];
        yield 'number as null' => [AttributeType::Number, null];
        yield 'number as bool' => [AttributeType::Number, true];
        yield 'boolean as int' => [AttributeType::Boolean, 1];
        yield 'boolean as string' => [AttributeType::Boolean, 'true'];
        yield 'date as timestamp' => [AttributeType::Date, 1700000000];
        yield 'date in another format' => [AttributeType::Date, '28.02.2026'];
        yield 'date with time' => [AttributeType::Date, '2026-02-28 10:00'];
        yield 'date without leading zeros' => [AttributeType::Date, '2026-2-8'];
        yield 'impossible date' => [AttributeType::Date, '2026-02-30'];
        yield 'not a leap year' => [AttributeType::Date, '2027-02-29'];
        yield 'empty date' => [AttributeType::Date, ''];
        yield 'unknown option' => [AttributeType::Select, 'unknown'];
        yield 'option of another case' => [AttributeType::Select, 'PVP'];
        yield 'option as list' => [AttributeType::Select, ['pvp']];
        yield 'option as number' => [AttributeType::Select, 1];
        yield 'multi select as string' => [AttributeType::MultiSelect, 'pvp'];
        yield 'multi select with object' => [AttributeType::MultiSelect, ['a' => 'pvp']];
        yield 'multi select with unknown option' => [AttributeType::MultiSelect, ['pvp', 'unknown']];
        yield 'multi select with duplicates' => [AttributeType::MultiSelect, ['pvp', 'pvp']];
        yield 'multi select with non-string' => [AttributeType::MultiSelect, [1]];
    }

    public function testRejectsOtherValuesWithMessage(): void
    {
        foreach (self::rejectedValues() as $case => $arguments) {
            try {
                $this->checkRejectsOtherValuesWithMessage(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkRejectsOtherValuesWithMessage(AttributeType $type, mixed $raw): void
    {
        $result = AttributeValueNormalizer::normalize($type, $raw, $this->field($type));

        self::assertIsString($result);
        self::assertNotSame('', $result);
    }

    public function testSelectWithoutFieldHasNoOptionsToChooseFrom(): void
    {
        self::assertIsString(AttributeValueNormalizer::normalize(AttributeType::Select, 'pvp', null));
        self::assertIsString(AttributeValueNormalizer::normalize(AttributeType::MultiSelect, ['pvp'], null));
    }

    public function testNumberTypeNeedsNoField(): void
    {
        $result = AttributeValueNormalizer::normalize(AttributeType::Number, 7, null);

        self::assertInstanceOf(NormalizedValue::class, $result);
        self::assertSame(7, $result->value);
    }

    private function field(AttributeType $type): AttributeField
    {
        $options = $type->hasOptions()
            ? [
                new AttributeOption('pvp', new LocalizedText(['ru' => 'PvP'])),
                new AttributeOption('pve', new LocalizedText(['ru' => 'PvE'])),
            ]
            : [];

        return new AttributeField('field', $type, new LocalizedText(['ru' => 'Поле']), false, false, 1, $options);
    }
}
