<?php

declare(strict_types=1);

namespace App\Feedback\Presentation\Http\Request;

use App\Shared\Presentation\Http\Request\NoNullCharacter;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class FeedbackRequest
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Email(normalizer: 'trim')]
        #[Assert\Length(max: 180)]
        public string $email,

        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        #[NoNullCharacter]
        public string $subject,

        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 5000)]
        #[NoNullCharacter]
        public string $message,

        /**
         * Honeypot: the frontend renders it hidden, so people leave it empty and bots fill it in.
         */
        public ?string $website = null,
    ) {
    }

    #[Ignore]
    public function isBot(): bool
    {
        return null !== $this->website && '' !== trim($this->website);
    }
}
