<?php

declare(strict_types=1);

namespace App\User\Presentation\Http\Request;

use App\Shared\Application\Security\PasswordPolicy;
use App\User\Domain\SimplePasswordRule;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class NotSimplePasswordValidator extends ConstraintValidator
{
    public function validate(#[\SensitiveParameter] mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof NotSimplePassword) {
            throw new UnexpectedTypeException($constraint, NotSimplePassword::class);
        }

        // A blank or out-of-range password already has its own error; simplicity is reported only for a valid length.
        if (!\is_string($value)) {
            return;
        }

        $length = mb_strlen($value);

        if ($length < PasswordPolicy::MIN_LENGTH || $length > PasswordPolicy::MAX_LENGTH) {
            return;
        }

        if (SimplePasswordRule::isSimple($value)) {
            $this->context->buildViolation($constraint->message)
                ->setCode(NotSimplePassword::TOO_SIMPLE_ERROR)
                ->addViolation();
        }
    }
}
