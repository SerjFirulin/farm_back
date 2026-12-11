<?php

declare(strict_types=1);

namespace App\Cms\Domain\Model;

use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * A static site page (e.g. "about", "rules"), available on the site when published.
 */
class Page
{
    public const string SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

    private ?int $id = null;

    private string $slug;

    private LocalizedText $title;

    private LocalizedText $content;

    private PageStatus $status;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    public function __construct(string $slug, LocalizedText $title, LocalizedText $content, PageStatus $status, \DateTimeImmutable $now)
    {
        $this->apply($slug, $title, $content, $status);
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function update(string $slug, LocalizedText $title, LocalizedText $content, PageStatus $status, \DateTimeImmutable $now): void
    {
        $this->apply($slug, $title, $content, $status);
        $this->updatedAt = $now;
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Page is not persisted yet.');
        }

        return $this->id;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function title(): LocalizedText
    {
        return $this->title;
    }

    public function content(): LocalizedText
    {
        return $this->content;
    }

    public function status(): PageStatus
    {
        return $this->status;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function apply(string $slug, LocalizedText $title, LocalizedText $content, PageStatus $status): void
    {
        if (1 !== preg_match(self::SLUG_PATTERN, $slug)) {
            throw new DomainRuleViolation('invalid_slug', 'Slug may contain only lowercase latin letters, digits and single hyphens.');
        }

        $this->slug = $slug;
        $this->title = $title;
        $this->content = $content;
        $this->status = $status;
    }
}
