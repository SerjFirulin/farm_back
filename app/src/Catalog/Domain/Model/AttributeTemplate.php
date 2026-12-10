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

        usort($fields, static fn (AttributeField $a, AttributeField $b): int => [$a->position, $a->key] <=> [$b->position, $b->key]);

        $this->name = $name;
        $this->description = $description;
        $this->fields = array_map(static fn (AttributeField $field): array => $field->toArray(), $fields);
    }
}
