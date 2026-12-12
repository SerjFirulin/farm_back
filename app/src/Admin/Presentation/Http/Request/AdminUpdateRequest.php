<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http\Request;

use App\Admin\Application\AdminPasswordPolicy;
use App\Admin\Domain\Model\AdminRole;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class AdminUpdateRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(callback: [AdminRequest::class, 'roles'])]
        public string $role,

        /** Omit to keep the password; a new one (12–4096 characters) signs the admin out everywhere. */
        #[Assert\Length(min: AdminPasswordPolicy::MIN_LENGTH, max: AdminPasswordPolicy::MAX_LENGTH)]
        #[\SensitiveParameter]
        public ?string $password = null,
    ) {
    }

    public function role(): AdminRole
    {
        return AdminRole::from($this->role);
    }
}
