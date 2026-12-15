<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

use App\ContentCollection\Domain\Model\AiCallResult;
use App\ContentCollection\Domain\Model\ItemReason;
use App\ContentCollection\Domain\Model\SectionReason;

/**
 * What asking the AI service about one record gave the section:
 * - an answer about the record (to check, or refused, cut, rejected) — the attempt of the record is counted;
 * - not sent (limits, time, requests stopped) — the record is put off;
 * - a failure of the service — no more requests in this run, the section fails, the record is put off.
 */
final readonly class AiOutcome
{
    private function __construct(
        public ?AiExchange $exchange,
        public ?ItemReason $itemReason,
        public ?SectionReason $failure,
        public ?string $detail,
    ) {
    }

    public static function answer(AiExchange $exchange): self
    {
        if (!$exchange->result->countsAttempt()) {
            throw new \LogicException(\sprintf('"%s" is not an answer about a record.', $exchange->result->value));
        }

        return new self($exchange, null, null, $exchange->detail);
    }

    public static function notSent(ItemReason $reason): self
    {
        return new self(null, $reason, null, null);
    }

    public static function serviceFailed(AiCallResult $result, ?string $detail): self
    {
        $failure = AiReasons::serviceFailure($result);

        return new self(null, new ItemReason($failure->code, $failure->text), $failure, $detail);
    }

    public function isAnswer(): bool
    {
        return null !== $this->exchange;
    }

    public function isServiceFailure(): bool
    {
        return null !== $this->failure;
    }
}
