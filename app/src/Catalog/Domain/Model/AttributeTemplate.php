<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

use App\Shared\Domain\Exception\DomainRuleViolation;

/**
 * Reusable set of server characteristics for one game.
 *
 * @phpstan-import-type AttributeFieldData from AttributeField
 */
class AttributeTemplate
{
    /** Key of the attribute whose options are chronicles: each one has a page /games/{game}/{option}. */
    public const string CHRONICLES_KEY = 'chronicles';

    /**
     * Words taken by other pages at the chronicle level of the address (/games/{game}/rates/..., /games/{game}/new-servers),
     * so a chronicle with such a code could not be opened (T-122).
     */
    public const array RESERVED_CHRONICLE_CODES = ['rates', 'new-servers'];

    private ?int $id = null;

    private string $name;

    private ?string $description;

    /** @var list<AttributeFieldData> */
    private array $fields;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    /**
     * @param list<AttributeField> $fields
     */
    public function __construct(
        private Game $game,
        string $name,
        ?string $description,
        array $fields,
        \DateTimeImmutable $now,
    ) {
        $this->apply($name, $description, $fields);
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * @param list<AttributeField> $fields
     */
    public function update(string $name, ?string $description, array $fields, \DateTimeImmutable $now): void
    {
        $this->apply($name, $description, $fields);
        $this->updatedAt = $now;
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Attribute template is not persisted yet.');
        }

        return $this->id;
    }

    public function game(): Game
    {
        return $this->game;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    /**
     * @return list<AttributeField> ordered by position
     */
    public function fields(): array
    {
        return array_map(AttributeField::fromArray(...), $this->fields);
    }

    public function field(string $key): ?AttributeField
    {
        foreach ($this->fields() as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param list<AttributeField> $fields
     */
    private function apply(string $name, ?string $description, array $fields): void
    {
        $keys = array_map(static fn (AttributeField $field): string => $field->key, $fields);

        if (\count($keys) !== \count(array_unique($keys))) {
            throw new DomainRuleViolation('duplicate_attribute_key', 'Template fields must have unique keys.');
        }

        self::assertNoReservedChronicle($fields);

        usort($fields, static fn (AttributeField $a, AttributeField $b): int => [$a->position, $a->key] <=> [$b->position, $b->key]);

        $this->name = $name;
        $this->description = $description;
        $this->fields = array_map(static fn (AttributeField $field): array => $field->toArray(), $fields);
    }

    /**
     * @param list<AttributeField> $fields in the order of the request
     */
    private static function assertNoReservedChronicle(array $fields): void
    {
        $violations = [];

        foreach ($fields as $fieldIndex => $field) {
            if (self::CHRONICLES_KEY !== $field->key) {
                continue;
            }

            foreach ($field->options as $optionIndex => $option) {
                if (\in_array($option->value, self::RESERVED_CHRONICLE_CODES, true)) {
                    $violations[] = [
                        'field' => \sprintf('fields[%d].options[%d].value', $fieldIndex, $optionIndex),
                        'message' => \sprintf('"%s" is the address of another page and cannot be a chronicle code.', $option->value),
                    ];
                }
            }
        }

        if ([] !== $violations) {
            throw new DomainRuleViolation('reserved_chronicle_code', \sprintf('Chronicle codes cannot be: %s.', implode(', ', self::RESERVED_CHRONICLE_CODES)), $violations);
        }
    }
}
