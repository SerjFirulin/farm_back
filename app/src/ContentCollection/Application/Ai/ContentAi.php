<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

use App\ContentCollection\Application\CollectionSchedule;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\AiCallRepository;
use App\ContentCollection\Domain\CollectionRunRepository;
use App\ContentCollection\Domain\Model\AiCall;
use App\ContentCollection\Domain\Model\AiCallResult;
use App\ContentCollection\Domain\Model\CollectionRunSection;
use App\ContentCollection\Domain\Model\ItemReason;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Requests to the AI service of the sections "news" and "leagues" (T-166, document analyst, 2.4, 2.5, 5.1):
 * - at most CONTENT_AI_CALLS_PER_RUN requests per run and CONTENT_AI_CALLS_PER_DAY per Moscow day for both sections,
 *   every request sent counts, a retry included;
 * - no new request when less than 90 s of the run are left; a request waits at most 60 s and 30 s less than is left;
 * - overloaded or unreachable: one retry after "retry-after" (at most 30 s) or 5 s, then no more requests in the run;
 * - a rejected key, no money or an unknown model: no more requests in the run.
 * The counts are kept in the database, so both sections of a run and every process see the same numbers.
 */
final readonly class ContentAi
{
    public const int MIN_SECONDS_FOR_REQUEST = 90;
    public const int REQUEST_TIMEOUT = 60;
    public const int TIMEOUT_MARGIN = 30;
    public const int RETRY_WAIT = 5;
    public const int RETRY_MAX_WAIT = 30;

    public function __construct(
        private AiTextClient $client,
        private AiCallRepository $calls,
        private CollectionRunRepository $runs,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.content_collection')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Why a request cannot be sent now; null when it can. A dry run passes the requests it would have sent so far.
     */
    public function obstacle(SectionContext $context, AiSettings $settings, int $plannedInRun = 0): ?ItemReason
    {
        if (!$context->dryRun && null !== $this->calls->findStopInRun($context->runId)) {
            return AiReasons::notCalled();
        }

        if ($this->calls->countInRun($context->runId) + $plannedInRun >= $settings->callsPerRun) {
            return AiReasons::runLimit($settings->callsPerRun);
        }

        if ($this->callsToday() + $plannedInRun >= $settings->callsPerDay) {
            return AiReasons::dailyLimit($settings->callsPerDay);
        }

        if ($this->secondsLeft($context) < self::MIN_SECONDS_FOR_REQUEST) {
            return AiReasons::timeBudget();
        }

        return null;
    }

    /**
     * Asks about one record. Never in a dry run.
     *
     * @param string      $section   code of the section, for the record of the request
     * @param string|null $sourceUrl address of the source record, for the record of the request and the log
     */
    public function ask(SectionContext $context, AiSettings $settings, string $section, ?string $sourceUrl, AiPrompt $prompt): AiOutcome
    {
        if ($context->dryRun) {
            throw new \LogicException('A dry run does not send requests to the AI service.');
        }

        $obstacle = $this->obstacle($context, $settings);

        if (null !== $obstacle) {
            return AiOutcome::notSent($obstacle);
        }

        $exchange = $this->send($context, $settings, $section, $sourceUrl, $prompt, false);

        if (AiCallResult::Unavailable === $exchange->result) {
            $this->clock->sleep(min($exchange->retryAfter ?? self::RETRY_WAIT, self::RETRY_MAX_WAIT, max(0, $this->secondsLeft($context))));
            $obstacle = $this->obstacle($context, $settings);

            if (null !== $obstacle) {
                return AiOutcome::notSent($obstacle);
            }

            $exchange = $this->send($context, $settings, $section, $sourceUrl, $prompt, true);
        }

        if (AiCallResult::Unavailable === $exchange->result || $exchange->result->stopsCalls()) {
            return AiOutcome::serviceFailed($exchange->result, $exchange->detail);
        }

        return AiOutcome::answer($exchange);
    }

    /**
     * The failure of the service after which no more requests are sent in this run, also when another section met it,
     * with the same explanation (detail) as the section that met it (contract, 2.2); null when requests are not stopped.
     */
    public function stopOfRun(SectionContext $context): ?AiOutcome
    {
        $stop = $this->calls->findStopInRun($context->runId);

        if (null === $stop) {
            return null;
        }

        $failure = AiReasons::serviceFailure($stop->result());
        $section = $this->stoppingSection($context->runId, $stop->section());
        $detail = $failure->code === $section?->reason()?->code ? $section->detail() : null;

        return AiOutcome::serviceFailed($stop->result(), $detail ?? \sprintf(
            'AI service answered %s to a request of the section "%s"; no more requests in this run.',
            null === $stop->httpStatus() ? 'with an error' : 'HTTP '.$stop->httpStatus(),
            $stop->section(),
        ));
    }

    /**
     * Requests sent since 00:00 Moscow time today, by both sections.
     */
    public function callsToday(): int
    {
        $now = $this->clock->now();
        $dayStart = $now->setTimezone(new \DateTimeZone(CollectionSchedule::TIMEZONE))->setTime(0, 0)->setTimezone($now->getTimezone());

        return $this->calls->countSince($dayStart);
    }

    private function send(SectionContext $context, AiSettings $settings, string $section, ?string $sourceUrl, AiPrompt $prompt, bool $retry): AiExchange
    {
        $timeout = min(self::REQUEST_TIMEOUT, $this->secondsLeft($context) - self::TIMEOUT_MARGIN);
        $started = hrtime(true);
        $exchange = $this->client->send($settings, $prompt, (float) $timeout);
        $durationMs = intdiv(hrtime(true) - $started, 1_000_000);
        $stops = $exchange->result->stopsCalls() || ($retry && AiCallResult::Unavailable === $exchange->result);

        $this->calls->add(new AiCall(
            $context->runId,
            $section,
            $sourceUrl,
            $exchange->result,
            $stops,
            $exchange->httpStatus,
            $exchange->inputTokens,
            $exchange->outputTokens,
            $durationMs,
            $this->clock->now(),
        ));

        $this->logger->info('Content collection run {run}: AI request of section {section} for {source}{retry}: HTTP {status}, {result}, tokens {input} in / {output} out, {duration} ms.{detail}', [
            'run' => $context->runId,
            'section' => $section,
            'source' => $sourceUrl ?? '—',
            'retry' => $retry ? ' (retry)' : '',
            'status' => $exchange->httpStatus ?? '—',
            'result' => $exchange->result->value,
            'input' => $exchange->inputTokens ?? '—',
            'output' => $exchange->outputTokens ?? '—',
            'duration' => $durationMs,
            'detail' => null === $exchange->detail ? '' : ' '.$exchange->detail,
        ]);

        return $exchange;
    }

    /**
     * The record of the section of the run whose request stopped the requests; null when there is none.
     */
    private function stoppingSection(int $runId, string $code): ?CollectionRunSection
    {
        foreach ($this->runs->findById($runId)?->sections() ?? [] as $section) {
            if ($section->code() === $code) {
                return $section;
            }
        }

        return null;
    }

    private function secondsLeft(SectionContext $context): int
    {
        return $context->deadline->getTimestamp() - $this->clock->now()->getTimestamp();
    }
}
