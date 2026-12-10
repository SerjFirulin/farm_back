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
    /** The page key holds 64 characters; the rest is left for "chronicle:{game id}:". */
    public const int MAX_CHRONICLE_LENGTH = 43;

    private ?int $id = null;

    /** "home", "news", "game:{id}" or "chronicle:{game id}:{code}"; unique. */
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

    private ?LocalizedText $textTitle = null;

    private ?LocalizedText $text = null;

    private \DateTimeImmutable $updatedAt;

    public function __construct(
        private SeoPageType $pageType,
        private ?Game $game,
        private ?string $chronicle,
        SeoFields $fields,
        \DateTimeImmutable $now,
    ) {
        $this->pageKey = self::key($pageType, $game, $chronicle);
        $this->change($fields, $now);
    }

    /**
     * @throws DomainRuleViolation when the game or the chronicle does not match the page type
     */
    public static function key(SeoPageType $pageType, ?Game $game, ?string $chronicle): string
    {
        $isChronicle = SeoPageType::Chronicle === $pageType;

        if (($isChronicle || SeoPageType::Game === $pageType) !== (null !== $game)) {
            throw new DomainRuleViolation('invalid_seo_page', 'A game is required for the game and chronicle pages and not allowed for other pages.');
        }

        if ($isChronicle !== (null !== $chronicle)) {
            throw new DomainRuleViolation('invalid_seo_page', 'A chronicle is required for the chronicle page and not allowed for other pages.');
        }

        $key = $pageType->value;

        if (null !== $game) {
            $key .= ':'.$game->id();
        }

        if (null !== $chronicle) {
            $key .= ':'.$chronicle;
        }

        return $key;
    }

    public function change(SeoFields $fields, \DateTimeImmutable $now): void
    {
        if (SeoPageType::Chronicle !== $this->pageType && (null !== $fields->textTitle || null !== $fields->text)) {
            throw new DomainRuleViolation('invalid_seo_page', 'A heading and a text are allowed only for the chronicle page.');
        }

        $this->metaTitle = $fields->metaTitle;
        $this->metaDescription = $fields->metaDescription;
        $this->metaKeywords = $fields->metaKeywords;
        $this->h1 = $fields->h1;
        $this->ogTitle = $fields->ogTitle;
        $this->ogDescription = $fields->ogDescription;
        $this->ogImage = $fields->ogImage;
        $this->canonicalUrl = $fields->canonicalUrl;
        $this->robots = $fields->robots;
        $this->textTitle = $fields->textTitle;
        $this->text = $fields->text;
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

    public function chronicle(): ?string
    {
        return $this->chronicle;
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
            $this->textTitle,
            $this->text,
        );
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
