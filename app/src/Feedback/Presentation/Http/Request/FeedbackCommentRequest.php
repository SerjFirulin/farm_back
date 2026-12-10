<?php

declare(strict_types=1);

namespace App\Feedback\Presentation\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class FeedbackCommentRequest
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 5000)]
        public string $text,
    ) {
    }
}
