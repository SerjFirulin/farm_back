<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

use App\Catalog\Domain\Attribute\ServerAttributes;
use App\Media\Domain\Model\MediaFile;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * A game server listed in the catalog. It is shown while it is active and has a current placement.
 * Servers are never deleted, only deactivated.
 *
 * @phpstan-import-type TemplateValues from ServerAttributes
 * @phpstan-import-type CustomAttributeData from ServerAttributes
 */
class Server
{
    private ?int $id = null;

    private ?AttributeTemplate $template;

    private ServerProfile $profile;

    /** @var TemplateValues */
    private array $attributeValues;

    /** @var list<CustomAttributeData> */
    private array $customAttributes;

    private bool $active;

    private ?MediaFile $logo = null;

    /** Placed by the administration (shown with the VIP mark); false for servers added by an automatic import (T-136). */
    private bool $vip = true;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    public function __construct(
        private Game $game,
        ?AttributeTemplate $template,
        ServerProfile $profile,
        ServerAttributes $attributes,
        bool $active,
        \DateTimeImmutable $now,
    ) {
        $this->apply($template, $profile, $attributes, $active);
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function update(?AttributeTemplate $template, ServerProfile $profile, ServerAttributes $attributes, bool $active, \DateTimeImmutable $now): void
    {
        $this->apply($template, $profile, $attributes, $active);
        $this->updatedAt = $now;
    }

    public function changeLogo(?MediaFile $logo, \DateTimeImmutable $now): void
    {
        $this->logo = $logo;
        $this->updatedAt = $now;
    }

    public function logo(): ?MediaFile
    {
        return $this->logo;
    }

    public function changeVip(bool $vip, \DateTimeImmutable $now): void
    {
        $this->vip = $vip;
        $this->updatedAt = $now;
    }

    public function isVip(): bool
    {
        return $this->vip;
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Server is not persisted yet.');
        }

        return $this->id;
    }

    public function game(): Game
    {
        return $this->game;
    }

    public function template(): ?AttributeTemplate
    {
        return $this->template;
    }

    public function name(): string
    {
        return $this->profile->name;
    }

    public function url(): string
    {
        return $this->profile->url;
    }

    public function description(): ?LocalizedText
    {
        return $this->profile->description;
    }

    public function likesCount(): int
    {
        return $this->profile->likesCount;
    }

    public function online(): int
    {
        return $this->profile->online;
    }

    public function maxOnline(): ?int
    {
        return $this->profile->maxOnline;
    }

    public function openingDate(): ?\DateTimeImmutable
    {
        return $this->profile->openingDate;
    }

    public function openingTime(): ?\DateTimeImmutable
    {
        return $this->profile->openingTime;
    }

    public function attributes(): ServerAttributes
    {
        return new ServerAttributes($this->attributeValues, $this->customAttributes);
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

    private function apply(?AttributeTemplate $template, ServerProfile $profile, ServerAttributes $attributes, bool $active): void
    {
        if (null !== $template && $template->game() !== $this->game) {
            throw new DomainRuleViolation('template_game_mismatch', 'Attribute template belongs to another game.');
        }

        $this->template = $template;
        $this->profile = $profile;
        $this->attributeValues = $attributes->values;
        $this->customAttributes = $attributes->custom;
        $this->active = $active;
    }
}
