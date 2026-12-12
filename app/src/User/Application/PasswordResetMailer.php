<?php

declare(strict_types=1);

namespace App\User\Application;

use App\Shared\Domain\Locale;

interface PasswordResetMailer
{
    /**
     * Queues the e-mail with the link for setting a new password.
     */
    public function sendResetLink(string $recipient, #[\SensitiveParameter] string $link, string $siteName, Locale $locale): void;
}
