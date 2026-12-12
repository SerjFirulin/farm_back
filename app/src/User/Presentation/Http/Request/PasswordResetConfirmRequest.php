<?php

declare(strict_types=1);

namespace App\User\Presentation\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PasswordResetConfirmRequest
{
    /**
     * Only the format is checked here; a well-formed but wrong token is answered as an invalid link.
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 256)]
        #[\SensitiveParameter]
        public string $token,

        #[NewUserPassword]
        #[\SensitiveParameter]
        public string $password,
    ) {
    }
}
