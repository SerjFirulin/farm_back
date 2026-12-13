<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Application\Admin\ServerGroupData;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Shared\Presentation\Http\Request\ShortLocalizedTextRequest;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ServerGroupRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 64)]
        public string $code,

        #[Assert\Valid]
        public ShortLocalizedTextRequest $title,

        #[Assert\PositiveOrZero]
        public int $position = 0,

        public bool $isActive = true,

        #[Assert\Positive]
        public ?int $serversLimit = null,

        #[Assert\Choice(callback: [ServerGroupSortMode::class, 'values'])]
        public string $sortMode = ServerGroupSortMode::CreatedAt->value,

        #[Assert\Choice(callback: [ServerGroupDisplayMode::class, 'values'])]
        public string $displayMode = ServerGroupDisplayMode::List->value,
    ) {
    }

    public function toData(): ServerGroupData
    {
        return new ServerGroupData(
            $this->code,
            $this->title->toLocalizedText(),
            $this->position,
            $this->isActive,
            $this->serversLimit,
            ServerGroupSortMode::from($this->sortMode),
            ServerGroupDisplayMode::from($this->displayMode),
        );
    }
}
