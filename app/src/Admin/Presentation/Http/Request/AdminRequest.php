<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http\Request;

use App\Admin\Application\AdminPasswordPolicy;
use App\Admin\Domain\Model\AdminRole;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class AdminRequest
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Email(normalizer: 'trim')]
        #[Assert\Length(max: 180)]
        public string $email,

        /** 12–4096 characters; existing shorter passwords still sign in. */
        #[Assert\NotBlank]
        #[Assert\Length(min: AdminPasswordPolicy::MIN_LENGTH, max: AdminPasswordPolicy::MAX_LENGTH)]
        #[\SensitiveParameter]
        public string $password,

        #[Assert\NotBlank]
        #[Assert\Choice(callback: [self::class, 'roles'])]
        public string $role,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function roles(): array
    {
        return array_map(static fn (AdminRole $role): string => $role->value, AdminRole::cases());
    }
}
