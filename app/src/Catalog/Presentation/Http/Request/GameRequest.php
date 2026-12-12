<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Application\Admin\GameData;
use App\Shared\Presentation\Http\Request\ShortLocalizedTextRequest;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class GameRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public string $slug,

        #[Assert\Valid]
        public ShortLocalizedTextRequest $name,

        #[Assert\PositiveOrZero]
        public int $position = 0,

        public bool $isActive = true,

        /** Uploaded image id; null removes the logo. */
        #[Assert\Positive]
        public ?int $logoId = null,
    ) {
    }

    public function toData(): GameData
    {
        return new GameData($this->slug, $this->name->toLocalizedText(), $this->position, $this->isActive, $this->logoId);
    }
}
