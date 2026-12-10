<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog;

use App\Catalog\Domain\Attribute\AttributeValueInput;
use App\Catalog\Domain\Attribute\CustomAttributeInput;
use App\Catalog\Domain\Attribute\ServerAttributesBuilder;
use App\Catalog\Domain\Model\AttributeType;
use App\Shared\Domain\Exception\DomainRuleViolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServerAttributesBuilderTest extends TestCase
{
    use CatalogFixtures;

    public function testStoresNormalizedValuesAndCustomAttributes(): void
    {
        $attributes = (new ServerAttributesBuilder())->build(
            $this->template(),
            [
                new AttributeValueInput('pvp', true),
                new AttributeValueInput('opened', '2026-11-27'),
                new AttributeValueInput('chronicles', 'interlude'),
                new AttributeValueInput('rates', 5),
            ],
            [new CustomAttributeInput('note', AttributeType::Text, $this->text('Заметка'), 10, ['ru' => 'Без доната'])],
        );

        self::assertSame(['rates' => 5, 'chronicles' => 'interlude', 'pvp' => true, 'opened' => '2026-11-27'], $attributes->values);
        self::assertSame(
            [['key' => 'note', 'type' => 'text', 'label' => ['ru' => 'Заметка'], 'value' => ['ru' => 'Без доната'], 'position' => 10]],
            $attributes->custom,
        );
    }

    public function testOptionalFieldsMayBeOmitted(): void
    {
        $attributes = (new ServerAttributesBuilder())->build($this->template(), [new AttributeValueInput('rates', 1.5)], []);

        self::assertSame(['rates' => 1.5], $attributes->values);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function invalidValues(): iterable
    {
        yield 'number as string' => ['rates', '5'];
        yield 'boolean as int' => ['pvp', 1];
        yield 'impossible date' => ['opened', '2026-02-30'];
        yield 'date with time' => ['opened', '2026-11-27 10:00'];
        yield 'unknown option' => ['chronicles', 'classic'];
        yield 'option as list' => ['chronicles', ['interlude']];
    }

    #[DataProvider('invalidValues')]
    public function testRejectsValueOfWrongType(string $key, mixed $value): void
    {
        $values = [new AttributeValueInput($key, $value)];

        if ('rates' !== $key) {
            $values[] = new AttributeValueInput('rates', 5);
        }

        try {
            (new ServerAttributesBuilder())->build($this->template(), $values, []);
            self::fail('Expected DomainRuleViolation.');
        } catch (DomainRuleViolation $exception) {
            self::assertSame(['attributes.'.$key], array_column($exception->violations, 'field'));
        }
    }

    public function testRequiresRequiredFieldAndRejectsValuesWithoutTemplate(): void
    {
        try {
            (new ServerAttributesBuilder())->build($this->template(), [], []);
            self::fail('Expected DomainRuleViolation.');
        } catch (DomainRuleViolation $exception) {
            self::assertSame(['attributes.rates'], array_column($exception->violations, 'field'));
        }

        $this->expectException(DomainRuleViolation::class);
        (new ServerAttributesBuilder())->build(null, [new AttributeValueInput('rates', 5)], []);
    }

    public function testRejectsSelectAndDuplicateCustomAttributes(): void
    {
        try {
            (new ServerAttributesBuilder())->build(null, [], [
                new CustomAttributeInput('mode', AttributeType::Select, $this->text('Режим'), 0, 'x'),
                new CustomAttributeInput('note', AttributeType::Text, $this->text('Заметка'), 0, ['ru' => 'a']),
                new CustomAttributeInput('note', AttributeType::Text, $this->text('Заметка'), 1, ['ru' => 'b']),
            ]);
            self::fail('Expected DomainRuleViolation.');
        } catch (DomainRuleViolation $exception) {
            self::assertSame(['attributes.mode', 'attributes.note'], array_column($exception->violations, 'field'));
        }
    }
}
