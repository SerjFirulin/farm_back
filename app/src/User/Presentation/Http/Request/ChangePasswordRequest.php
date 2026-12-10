<?php

declare(strict_types=1);

namespace App\User\Presentation\Http\Request;

use App\Shared\Application\Security\PasswordPolicy;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChangePasswordRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: PasswordPolicy::MAX_LENGTH)]
        #[\SensitiveParameter]
        public string $currentPassword,

        #[Assert\NotBlank]
        #[Assert\Length(min: PasswordPolicy::MIN_LENGTH, max: PasswordPolicy::MAX_LENGTH)]
        #[\SensitiveParameter]
        public string $newPassword,
    ) {
    }
}
