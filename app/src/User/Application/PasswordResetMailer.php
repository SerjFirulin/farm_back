<?php

declare(strict_types=1);

namespace App\User\Application;

use App\Shared\Domain\Locale;

interface PasswordResetMailer
{
    /**
     * Sends the e-mail with the link for setting a new password right away, without queueing it:
     * the link contains the token, which must not be stored in the queue.
     */
    public function sendResetLink(string $recipient, #[\SensitiveParameter] string $link, string $siteName, Locale $locale): void;
}
