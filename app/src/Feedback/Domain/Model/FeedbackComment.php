<?php

declare(strict_types=1);

namespace App\Feedback\Domain\Model;

use App\Admin\Domain\Model\Admin;

/**
 * Internal note of the administration on a feedback message; never shown to the sender.
 */
class FeedbackComment
{
    private ?int $id = null;

    public function __construct(
        private FeedbackMessage $message,
        private ?Admin $author,
        private string $text,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->text = trim($text);
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Feedback comment is not persisted yet.');
        }

        return $this->id;
    }

    public function message(): FeedbackMessage
    {
        return $this->message;
    }

    /**
     * Null when the administrator account was deleted.
     */
    public function author(): ?Admin
    {
        return $this->author;
    }

    public function text(): string
    {
        return $this->text;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
