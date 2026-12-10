<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Validator;

use App\Shared\Application\Html\RichTextSanitizer;
use App\Shared\Presentation\Http\Request\SanitizableRichText;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class SanitizableRichTextValidator extends ConstraintValidator
{
    public function __construct(
        private readonly RichTextSanitizer $richText,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof SanitizableRichText) {
            throw new UnexpectedTypeException($constraint, SanitizableRichText::class);
        }

        if (null === $value) {
            return;
        }

        if (!\is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        if ($this->richText->isTooComplex($value)) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
