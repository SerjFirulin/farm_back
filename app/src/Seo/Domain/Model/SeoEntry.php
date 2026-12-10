<?php

declare(strict_types=1);

namespace App\Seo\Domain\Model;

use App\Catalog\Domain\Model\Game;
use App\Media\Domain\Model\MediaFile;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * Manual SEO of one indexable page, with values for each language. One entry per page.
 */
class SeoEntry
{
    private ?int $id = null;

    /** "home", "news" or "game:{id}"; unique. */
    private string $pageKey;

    private ?LocalizedText $metaTitle = null;

    private ?LocalizedText $metaDescription = null;

    private ?LocalizedText $metaKeywords = null;

    private ?LocalizedText $h1 = null;

    private ?LocalizedText $ogTitle = null;

    private ?LocalizedText $ogDescription = null;

    private ?MediaFile $ogImage = null;

    private ?string $canonicalUrl = null;

    private ?string $robots = null;

    private \DateTimeImmutable $updatedAt;

    public function __construct(
        private SeoPageType $pageType,
        private ?Game $game,
        SeoFields $fields,
        \DateTimeImmutable $now,
    ) {
        if ((SeoPageType::Game === $pageType) !== (null !== $game)) {
            throw new DomainRuleViolation('invalid_seo_page', 'A game is required for the game page and not allowed for other pages.');
        }

        $this->pageKey = self::key($pageType, $game);
        $this->change($fields, $now);
    }

    public static function key(SeoPageType $pageType, ?Game $game): string
    {
        return null === $game ? $pageType->value : $pageType->value.':'.$game->id();
    }

    public function change(SeoFields $fields, \DateTimeImmutable $now): void
    {
        $this->metaTitle = $fields->metaTitle;
        $this->metaDescription = $fields->metaDescription;
        $this->metaKeywords = $fields->metaKeywords;
        $this->h1 = $fields->h1;
        $this->ogTitle = $fields->ogTitle;
        $this->ogDescription = $fields->ogDescription;
        $this->ogImage = $fields->ogImage;
        $this->canonicalUrl = $fields->canonicalUrl;
        $this->robots = $fields->robots;
        $this->updatedAt = $now;
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('SEO entry is not persisted yet.');
        }

        return $this->id;
    }

    public function pageType(): SeoPageType
    {
        return $this->pageType;
    }

    public function game(): ?Game
    {
        return $this->game;
    }

    public function fields(): SeoFields
    {
        return new SeoFields(
            $this->metaTitle,
            $this->metaDescription,
            $this->metaKeywords,
            $this->h1,
            $this->ogTitle,
            $this->ogDescription,
            $this->ogImage,
            $this->canonicalUrl,
            $this->robots,
        );
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
