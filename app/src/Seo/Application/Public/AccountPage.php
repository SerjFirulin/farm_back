<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

use App\Shared\Domain\Locale;

/**
 * Service pages of the site account that are never indexed (T-084, SEO document C1-C16).
 * Not a SeoPageType on purpose: they have no manual SEO, are not in the SEO admin and not in the sitemap.
 */
enum AccountPage: string
{
    case ForgotPassword = 'forgot_password';
    case ResetPassword = 'reset_password';

    public function path(): string
    {
        return match ($this) {
            self::ForgotPassword => SiteUrls::FORGOT_PASSWORD_PATH,
            self::ResetPassword => SiteUrls::RESET_PASSWORD_PATH,
        };
    }

    public function title(Locale $locale): string
    {
        return match ($this) {
            self::ForgotPassword => match ($locale) {
                Locale::Ru => 'Восстановление пароля',
                Locale::En => 'Password reset',
            },
            self::ResetPassword => match ($locale) {
                Locale::Ru => 'Новый пароль',
                Locale::En => 'New password',
            },
        };
    }
}
