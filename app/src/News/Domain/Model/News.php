<?php

declare(strict_types=1);

namespace App\News\Domain\Model;

use App\Catalog\Domain\Model\Game;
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

    /** Game the news is about; null when the game is not in the catalog or was deleted. */
    private ?Game $game;

    /** Link to the original of the news, http or https. */
    private ?string $sourceUrl;

    /** Stable key of a news loaded from a data file; null for news created in other ways. Never shown in the API. */
    private ?string $importKey = null;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    /** Last change of the visible content (texts, image) of a saved news; null when it was never changed. */
    private ?\DateTimeImmutable $contentChangedAt = null;

    public function __construct(NewsContent $content, NewsSeo $seo, NewsStatus $status, ?\DateTimeImmutable $publishedAt, int $likesCount, ?Game $game, ?string $sourceUrl, \DateTimeImmutable $now)
    {
        $this->apply($content, $seo, $status, $publishedAt, $likesCount, $game, $sourceUrl, $now);
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function update(NewsContent $content, NewsSeo $seo, NewsStatus $status, ?\DateTimeImmutable $publishedAt, int $likesCount, ?Game $game, ?string $sourceUrl, \DateTimeImmutable $now): void
    {
        $contentChanged = null !== $this->id && !$this->content->equals($content);
        $this->apply($content, $seo, $status, $publishedAt, $likesCount, $game, $sourceUrl, $now);
        $this->updatedAt = $now;

        if ($contentChanged) {
            $this->contentChangedAt = $now;
        }
    }

    public function changeImage(?MediaFile $image, \DateTimeImmutable $now): void
    {
        if (null !== $this->id && $this->image?->id() !== $image?->id()) {
            $this->contentChangedAt = $now;
        }

        $this->image = $image;
        $this->updatedAt = $now;
    }

    public function image(): ?MediaFile
    {
        return $this->image;
    }

    public function game(): ?Game
    {
        return $this->game;
    }

    public function sourceUrl(): ?string
    {
        return $this->sourceUrl;
    }

    public function importKey(): ?string
    {
        return $this->importKey;
    }

    /**
     * Whether the news already has exactly this data: a loaded news that did not change must stay untouched.
     */
    public function hasData(NewsContent $content, NewsSeo $seo, ?\DateTimeImmutable $publishedAt, ?Game $game, ?string $sourceUrl): bool
    {
        return $this->content->equals($content)
            && $this->seo->equals($seo)
            && $this->publishedAt?->getTimestamp() === $publishedAt?->getTimestamp()
            && $this->game?->id() === $game?->id()
            && $this->sourceUrl === $sourceUrl;
    }

    public function markImported(string $importKey): void
    {
        $this->importKey = $importKey;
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
     * Moment the visible content was last changed, but not earlier than the publication.
     */
    public function modifiedAt(): ?\DateTimeImmutable
    {
        if (null === $this->publishedAt) {
            return null;
        }

        if (null === $this->contentChangedAt || $this->contentChangedAt < $this->publishedAt) {
            return $this->publishedAt;
        }

        return $this->contentChangedAt;
    }

    /**
     * Publishing without a date publishes immediately. The date is kept in UTC: the column has no time zone,
     * so a date with another offset would be stored as a different moment.
     */
    private function apply(NewsContent $content, NewsSeo $seo, NewsStatus $status, ?\DateTimeImmutable $publishedAt, int $likesCount, ?Game $game, ?string $sourceUrl, \DateTimeImmutable $now): void
    {
        if ($likesCount < 0) {
            throw new DomainRuleViolation('invalid_counter', 'Likes count must not be negative.');
        }

        $publishedAt = NewsStatus::Published === $status ? ($publishedAt ?? $now) : $publishedAt;

        $this->content = $content;
        $this->seo = $seo;
        $this->status = $status;
        $this->publishedAt = $publishedAt?->setTimezone(new \DateTimeZone('UTC'));
        $this->likesCount = $likesCount;
        $this->game = $game;
        $this->sourceUrl = $sourceUrl;
    }
}
