<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http\Request;

use App\Shared\Application\Security\PasswordPolicy;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class AdminLoginRequest
{
    public function __construct(
        #[Assert\NotBlank]
        public string $email,

        #[Assert\NotBlank]
        #[Assert\Length(max: PasswordPolicy::MAX_LENGTH)]
        #[\SensitiveParameter]
        public string $password,
    ) {
    }
}
