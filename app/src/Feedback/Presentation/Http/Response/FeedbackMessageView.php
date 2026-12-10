<?php

declare(strict_types=1);

namespace App\Feedback\Presentation\Http\Response;

use App\Feedback\Domain\Model\FeedbackComment;
use App\Feedback\Domain\Model\FeedbackMessage;
use App\Feedback\Domain\Model\FeedbackStatus;

final readonly class FeedbackMessageView
{
    /**
     * @param list<array{id: int, author: ?string, text: string, created_at: \DateTimeImmutable}>|null $comments null in lists
     */
    public function __construct(
        public int $id,
        public string $email,
        public string $subject,
        public string $message,
        public FeedbackStatus $status,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
        public ?array $comments = null,
    ) {
    }

    /**
     * @param list<FeedbackComment>|null $comments
     */
    public static function fromMessage(FeedbackMessage $message, ?array $comments = null): self
    {
        return new self(
            $message->id(),
            $message->email(),
            $message->subject(),
            $message->message(),
            $message->status(),
            $message->createdAt(),
            $message->updatedAt(),
            null === $comments ? null : array_map(static fn (FeedbackComment $comment): array => [
                'id' => $comment->id(),
                'author' => $comment->author()?->email(),
                'text' => $comment->text(),
                'created_at' => $comment->createdAt(),
            ], $comments),
        );
    }
}
