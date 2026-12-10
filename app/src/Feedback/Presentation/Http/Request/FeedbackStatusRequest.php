<?php

declare(strict_types=1);

namespace App\Feedback\Presentation\Http\Request;

use App\Feedback\Domain\Model\FeedbackStatus;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class FeedbackStatusRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(callback: [FeedbackStatus::class, 'values'])]
        public string $status,
    ) {
    }

    public function status(): FeedbackStatus
    {
        return FeedbackStatus::from($this->status);
    }
}
