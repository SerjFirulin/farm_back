<?php

declare(strict_types=1);

namespace App\News\Application\ContentCollection;

use App\News\Domain\Model\NewsContent;

/**
 * What the answer of the AI service about a record means after the checks of the code (T-166, contract, 5.2, 5.4):
 * - publish: the texts passed every check;
 * - same event: the record is about the event of a news of the passed list;
 * - skip: the service decided it is no news, with the reason of the contract;
 * - invalid: the first failed check.
 * The league block is not checked here (that is the section "leagues"); it is kept when the answer has the right form.
 */
final readonly class NewsAnswer
{
    /**
     * @param array<string, mixed>|null $league the league block as received, untrusted
     */
    private function __construct(
        public ?NewsContent $content,
        public ?int $sameEventNewsId,
        public ?string $skipReason,
        public ?string $failedCheck,
        public ?string $kind,
        public ?array $league,
        public ?string $note,
    ) {
    }

    /**
     * @param array<string, mixed>|null $league
     */
    public static function publish(NewsContent $content, string $kind, ?array $league, ?string $note): self
    {
        return new self($content, null, null, null, $kind, $league, $note);
    }

    /**
     * @param array<string, mixed>|null $league
     */
    public static function sameEvent(int $newsId, string $kind, ?array $league, ?string $note): self
    {
        return new self(null, $newsId, null, null, $kind, $league, $note);
    }

    /**
     * @param array<string, mixed>|null $league
     */
    public static function skip(string $reason, string $kind, ?array $league, ?string $note): self
    {
        return new self(null, null, $reason, null, $kind, $league, $note);
    }

    /**
     * @param array<string, mixed>|null $league the block of an answer whose form was right but whose texts failed
     */
    public static function invalid(string $check, ?string $kind = null, ?array $league = null, ?string $note = null): self
    {
        return new self(null, null, null, $check, $kind, $league, $note);
    }

    /**
     * Whether the answer had the form of the contract, so its league block may be used by the section "leagues".
     */
    public function hasForm(): bool
    {
        return null !== $this->kind;
    }
}
