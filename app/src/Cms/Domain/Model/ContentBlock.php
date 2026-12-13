<?php

declare(strict_types=1);

namespace App\Cms\Domain\Model;

use App\Media\Domain\Model\MediaFile;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * An editable piece of site content identified by a code the frontend knows (e.g. "home_intro").
 * Where and how it is shown is decided by the frontend.
 */
class ContentBlock
{
    public const string CODE_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/D';

    private ?int $id = null;

    private string $code;

    private ?LocalizedText $title;

    private ?LocalizedText $content;

    private ?MediaFile $image;

    private int $position;

    private bool $active;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    public function __construct(
        string $code,
        ?LocalizedText $title,
        ?LocalizedText $content,
        ?MediaFile $image,
        int $position,
        bool $active,
        \DateTimeImmutable $now,
    ) {
        $this->apply($code, $title, $content, $image, $position, $active);
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function update(
        string $code,
        ?LocalizedText $title,
        ?LocalizedText $content,
        ?MediaFile $image,
        int $position,
        bool $active,
        \DateTimeImmutable $now,
    ): void {
        $this->apply($code, $title, $content, $image, $position, $active);
        $this->updatedAt = $now;
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Content block is not persisted yet.');
        }

        return $this->id;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function title(): ?LocalizedText
    {
        return $this->title;
    }

    public function content(): ?LocalizedText
    {
        return $this->content;
    }

    public function image(): ?MediaFile
    {
        return $this->image;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function apply(string $code, ?LocalizedText $title, ?LocalizedText $content, ?MediaFile $image, int $position, bool $active): void
    {
        if (1 !== preg_match(self::CODE_PATTERN, $code)) {
            throw new DomainRuleViolation('invalid_block_code', 'Code must start with a latin letter and contain only lowercase letters, digits and "_" (max 64).');
        }

        if ($position < 0) {
            throw new DomainRuleViolation('invalid_position', 'Position must not be negative.');
        }

        $this->code = $code;
        $this->title = $title;
        $this->content = $content;
        $this->image = $image;
        $this->position = $position;
        $this->active = $active;
    }
}
