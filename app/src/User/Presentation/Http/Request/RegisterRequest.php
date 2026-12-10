<?php

declare(strict_types=1);

namespace App\User\Presentation\Http\Request;

use App\Shared\Application\Security\PasswordPolicy;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RegisterRequest
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Email(normalizer: 'trim')]
        #[Assert\Length(max: 180, normalizer: 'trim')]
        public string $email,

        #[Assert\NotBlank]
        #[Assert\Length(min: PasswordPolicy::MIN_LENGTH, max: PasswordPolicy::MAX_LENGTH)]
        #[\SensitiveParameter]
        public string $password,
    ) {
    }
}
