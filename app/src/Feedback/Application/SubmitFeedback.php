<?php

declare(strict_types=1);

namespace App\Feedback\Application;

use App\Feedback\Domain\FeedbackRepository;
use App\Feedback\Domain\Model\FeedbackMessage;
use App\Settings\Application\SiteSettingsService;
use Psr\Clock\ClockInterface;

/**
 * Stores a message from the site form and notifies the addresses from the site settings.
 */
final readonly class SubmitFeedback
{
    public function __construct(
        private FeedbackRepository $messages,
        private FeedbackNotifier $notifier,
        private SiteSettingsService $settings,
        private ClockInterface $clock,
    ) {
    }

    public function submit(string $email, string $subject, string $text): FeedbackMessage
    {
        $message = new FeedbackMessage($email, $subject, $text, $this->clock->now());
        $this->messages->save($message);

        $recipients = $this->settings->current()->feedbackEmails();

        if ([] !== $recipients) {
            $this->notifier->notifyNewMessage($message, $recipients);
        }

        return $message;
    }
}
