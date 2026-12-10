<?php

declare(strict_types=1);

namespace App\Feedback\Application;

use App\Feedback\Domain\Model\FeedbackMessage;

interface FeedbackNotifier
{
    /**
     * @param list<string> $recipients
     */
    public function notifyNewMessage(FeedbackMessage $message, array $recipients): void;
}
