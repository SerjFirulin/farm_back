<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use App\Shared\Domain\Locale;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Locale of the current request, negotiated from Accept-Language by the framework (enabled_locales).
 */
final readonly class RequestLocale
{
    public function __construct(
        private RequestStack $requestStack,
        #[Autowire(param: 'kernel.default_locale')]
        private string $defaultLocale,
    ) {
    }

    public function current(): Locale
    {
        $locale = $this->requestStack->getCurrentRequest()?->getLocale() ?? $this->defaultLocale;

        return Locale::tryFrom($locale) ?? Locale::from($this->defaultLocale);
    }
}
