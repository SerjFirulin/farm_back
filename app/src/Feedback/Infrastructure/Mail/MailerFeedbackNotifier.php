<?php

declare(strict_types=1);

namespace App\Feedback\Infrastructure\Mail;

use App\Feedback\Application\FeedbackNotifier;
use App\Feedback\Domain\Model\FeedbackMessage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Plain text e-mail; sent asynchronously through the Messenger "async" transport.
 */
final readonly class MailerFeedbackNotifier implements FeedbackNotifier
{
    public function __construct(
        private MailerInterface $mailer,
        #[Autowire(env: 'MAILER_FROM')]
        private string $from,
    ) {
    }

    public function notifyNewMessage(FeedbackMessage $message, array $recipients): void
    {
        $email = (new Email())
            ->from($this->from)
            ->to(...array_map(static fn (string $recipient): Address => new Address($recipient), $recipients))
            ->replyTo($message->email())
            ->subject('Новое обращение #'.$message->id().': '.$message->subject())
            ->text(\sprintf(
                "Обращение #%d от %s\nТема: %s\n\n%s\n",
                $message->id(),
                $message->email(),
                $message->subject(),
                $message->message(),
            ));

        $this->mailer->send($email);
    }
}
