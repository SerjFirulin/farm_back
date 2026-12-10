<?php

declare(strict_types=1);

namespace App\News\Domain\Model;

use App\Media\Domain\Model\MediaFile;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * Gaming industry news written by the administration. Shown when published and published_at has come;
 * a future published_at schedules the publication.
 */
class News
{
    private ?int $id = null;

    private NewsContent $content;

    private NewsSeo $seo;

    private NewsStatus $status;

    private ?\DateTimeImmutable $publishedAt;

    private int $likesCount;

    private ?MediaFile $image = null;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    public function __construct(NewsContent $content, NewsSeo $seo, NewsStatus $status, ?\DateTimeImmutable $publishedAt, int $likesCount, \DateTimeImmutable $now)
    {
        $this->apply($content, $seo, $status, $publishedAt, $likesCount, $now);
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function update(NewsContent $content, NewsSeo $seo, NewsStatus $status, ?\DateTimeImmutable $publishedAt, int $likesCount, \DateTimeImmutable $now): void
    {
        $this->apply($content, $seo, $status, $publishedAt, $likesCount, $now);
        $this->updatedAt = $now;
    }

    public function changeImage(?MediaFile $image, \DateTimeImmutable $now): void
    {
        $this->image = $image;
        $this->updatedAt = $now;
    }

    public function image(): ?MediaFile
    {
        return $this->image;
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('News is not persisted yet.');
        }

        return $this->id;
    }

    public function title(): LocalizedText
    {
        return $this->content->title;
    }

    public function shortDescription(): ?LocalizedText
    {
        return $this->content->shortDescription;
    }

    public function content(): LocalizedText
    {
        return $this->content->content;
    }

    public function seo(): NewsSeo
    {
        return $this->seo;
    }

    public function status(): NewsStatus
    {
        return $this->status;
    }

    public function publishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function likesCount(): int
    {
        return $this->likesCount;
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
     * Publishing without a date publishes immediately.
     */
    private function apply(NewsContent $content, NewsSeo $seo, NewsStatus $status, ?\DateTimeImmutable $publishedAt, int $likesCount, \DateTimeImmutable $now): void
    {
        if ($likesCount < 0) {
            throw new DomainRuleViolation('invalid_counter', 'Likes count must not be negative.');
        }

        $this->content = $content;
        $this->seo = $seo;
        $this->status = $status;
        $this->publishedAt = NewsStatus::Published === $status ? ($publishedAt ?? $now) : $publishedAt;
        $this->likesCount = $likesCount;
    }
}
