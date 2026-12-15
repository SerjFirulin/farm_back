<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * One request sent to the AI service, a retry included. The limits per run and per Moscow day count these records;
 * neither the text of the request and the answer nor the key are kept.
 */
class AiCall
{
    private ?int $id = null;

    public function __construct(
        private int $runId,
        private string $section,
        private ?string $sourceUrl,
        private AiCallResult $result,
        private bool $stopsCalls,
        private ?int $httpStatus,
        private ?int $inputTokens,
        private ?int $outputTokens,
        private int $durationMs,
        private \DateTimeImmutable $createdAt,
    ) {
        if (null !== $sourceUrl && \strlen($sourceUrl) > ProcessedRecord::URL_MAX_LENGTH) {
            $this->sourceUrl = null;
        }
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function runId(): int
    {
        return $this->runId;
    }

    public function section(): string
    {
        return $this->section;
    }

    public function sourceUrl(): ?string
    {
        return $this->sourceUrl;
    }

    public function result(): AiCallResult
    {
        return $this->result;
    }

    public function stopsCalls(): bool
    {
        return $this->stopsCalls;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    public function inputTokens(): ?int
    {
        return $this->inputTokens;
    }

    public function outputTokens(): ?int
    {
        return $this->outputTokens;
    }

    public function durationMs(): int
    {
        return $this->durationMs;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
