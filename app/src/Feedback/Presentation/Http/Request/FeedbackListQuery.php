<?php

declare(strict_types=1);

namespace App\Feedback\Presentation\Http\Request;

use App\Feedback\Domain\Model\FeedbackStatus;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class FeedbackListQuery
{
    public function __construct(
        #[Assert\Choice(callback: [FeedbackStatus::class, 'values'])]
        public ?string $status = null,
    ) {
    }

    public function status(): ?FeedbackStatus
    {
        return null === $this->status ? null : FeedbackStatus::from($this->status);
    }
}
