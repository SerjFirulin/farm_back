<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Security;

use App\Shared\Presentation\Http\ApiProblemException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * kernel.controller runs before argument validation and #[RateLimit] (kernel.controller_arguments),
 * so a rejected request does not consume a sign-in attempt.
 */
#[AsEventListener(event: KernelEvents::CONTROLLER)]
final readonly class RequireCsrfProtectionListener
{
    public function __construct(
        private CsrfProtection $csrfProtection,
    ) {
    }

    public function __invoke(ControllerEvent $event): void
    {
        if ([] === $event->getAttributes(RequireCsrfProtection::class)) {
            return;
        }

        if ($this->csrfProtection->hasProof($event->getRequest())) {
            return;
        }

        throw new ApiProblemException(Response::HTTP_FORBIDDEN, CsrfProtection::ERROR_CODE, CsrfProtection::ERROR_MESSAGE);
    }
}
