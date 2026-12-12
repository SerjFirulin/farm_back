<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Mail;

use App\Shared\Domain\Locale;
use App\User\Application\PasswordResetMailer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Plain text e-mail, sent directly through the mail transport: it is called from the queue worker, and going through
 * MailerInterface would queue the e-mail again and store the link with the token in messenger_messages.
 * Texts: T-084, analyst document, section 8.
 */
final readonly class MailerPasswordResetMailer implements PasswordResetMailer
{
    private const array SUBJECTS = [
        'ru' => 'Восстановление пароля — %s',
        'en' => 'Password reset — %s',
    ];

    private const array BODIES = [
        'ru' => <<<'TEXT'
            Здравствуйте!

            Кто-то запросил восстановление пароля для аккаунта %1$s на сайте %2$s.

            Чтобы задать новый пароль, перейдите по ссылке:
            %3$s

            Ссылка действует 60 минут и сработает один раз. Если вы запросите ссылку ещё раз, эта перестанет работать.

            Если вы не запрашивали восстановление, просто удалите это письмо: пароль останется прежним.

            %2$s

            TEXT,
        'en' => <<<'TEXT'
            Hello,

            Someone requested a password reset for the account %1$s on %2$s.

            To set a new password, open this link:
            %3$s

            The link is valid for 60 minutes and works once. If you request another link, this one will stop working.

            If you did not request a reset, just delete this email: your password will stay the same.

            %2$s

            TEXT,
    ];

    public function __construct(
        private TransportInterface $transport,
        #[Autowire(env: 'MAILER_FROM')]
        private string $from,
    ) {
    }

    public function sendResetLink(string $recipient, #[\SensitiveParameter] string $link, string $siteName, Locale $locale): void
    {
        $email = (new Email())
            ->from($this->from)
            ->to(new Address($recipient))
            ->subject(\sprintf(self::SUBJECTS[$locale->value], $siteName))
            ->text(\sprintf(self::BODIES[$locale->value], $recipient, $siteName, $link));

        $this->transport->send($email);
    }
}
