<?php

declare(strict_types=1);

namespace App\Feedback\Domain\Model;

/**
 * A message sent through the site feedback form.
 */
class FeedbackMessage
{
    private ?int $id = null;

    private FeedbackStatus $status = FeedbackStatus::New;

    private \DateTimeImmutable $updatedAt;

    public function __construct(
        private string $email,
        private string $subject,
        private string $message,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->email = mb_strtolower(trim($email));
        $this->subject = trim($subject);
        $this->message = trim($message);
        $this->updatedAt = $createdAt;
    }

    public function changeStatus(FeedbackStatus $status, \DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->updatedAt = $now;
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Feedback message is not persisted yet.');
        }

        return $this->id;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function subject(): string
    {
        return $this->subject;
    }

    public function message(): string
    {
        return $this->message;
    }

    public function status(): FeedbackStatus
    {
        return $this->status;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
