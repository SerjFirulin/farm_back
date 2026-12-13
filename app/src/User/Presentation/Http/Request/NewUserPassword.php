<?php

declare(strict_types=1);

namespace App\User\Presentation\Http\Request;

use App\Shared\Application\Security\PasswordPolicy;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The one set of rules for a new password of a site user: registration, password change and password reset.
 * A rule added here applies to all three.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class NewUserPassword extends Assert\Compound
{
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\NotBlank(),
            new Assert\Length(min: PasswordPolicy::MIN_LENGTH, max: PasswordPolicy::MAX_LENGTH),
            new NotSimplePassword(),
        ];
    }
}
