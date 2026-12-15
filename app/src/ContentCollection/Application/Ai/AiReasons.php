<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

use App\ContentCollection\Domain\Model\AiCallResult;
use App\ContentCollection\Domain\Model\CollectionWarning;
use App\ContentCollection\Domain\Model\ItemReason;
use App\ContentCollection\Domain\Model\SectionReason;

/**
 * Codes and texts shared by the sections that use the AI service and read feeds (T-166, contract, 2.2–2.5), word for word.
 */
final class AiReasons
{
    public const string KEY_MISSING = 'ai_key_missing';
    public const string CONFIG_INVALID = 'ai_config_invalid';
    public const string RUN_LIMIT = 'ai_run_limit';
    public const string DAILY_LIMIT = 'ai_daily_limit';
    public const string TIME_BUDGET = 'time_budget';
    public const string NOT_CALLED = 'ai_not_called';
    public const string REQUEST_REJECTED = 'ai_request_rejected';
    public const string REFUSED = 'ai_refused';
    public const string INVALID_ANSWER = 'ai_invalid_answer';
    public const string WOULD_ASK = 'would_ask_ai';

    public static function keyMissing(): SectionReason
    {
        return new SectionReason(self::KEY_MISSING, 'Нет ключа ИИ-сервиса: раздел не работает. Ключ задаёт бизнес в настройках сервера');
    }

    public static function configInvalid(): SectionReason
    {
        return new SectionReason(self::CONFIG_INVALID, 'Неверные настройки ИИ-сервиса или источников на сервере: раздел не работает, подробности ниже');
    }

    public static function allSourcesFailed(): SectionReason
    {
        return new SectionReason('all_sources_failed', 'Ни одна лента не прочитана, подробности в предупреждениях');
    }

    /**
     * Failure of the service after which no more requests are sent in the run; the same code and text for the section
     * and for the record on which it happened.
     */
    public static function serviceFailure(AiCallResult $result): SectionReason
    {
        return match ($result) {
            AiCallResult::AuthFailed => new SectionReason('ai_auth_failed', 'ИИ-сервис не принял ключ'),
            AiCallResult::Billing => new SectionReason('ai_billing', 'ИИ-сервис отказал: закончились средства или лимит расходов'),
            AiCallResult::ModelUnavailable => new SectionReason('ai_model_unavailable', 'ИИ-сервис не нашёл модель, указанную в настройках сервера'),
            AiCallResult::Unavailable => new SectionReason('ai_unavailable', 'ИИ-сервис недоступен или перегружен: обращения в этом запуске прекращены, записи будут рассмотрены в следующий запуск'),
            default => throw new \LogicException(\sprintf('"%s" is not a failure of the AI service.', $result->value)),
        };
    }

    public static function runLimit(int $limit): ItemReason
    {
        return new ItemReason(self::RUN_LIMIT, \sprintf('Лимит обращений к ИИ за запуск (%d) исчерпан, запись будет рассмотрена в следующий запуск', $limit));
    }

    public static function dailyLimit(int $limit): ItemReason
    {
        return new ItemReason(self::DAILY_LIMIT, \sprintf('Лимит обращений к ИИ за сутки (%d) исчерпан, запись будет рассмотрена в следующие сутки', $limit));
    }

    public static function timeBudget(): ItemReason
    {
        return new ItemReason(self::TIME_BUDGET, 'Не хватило времени запуска, запись будет рассмотрена в следующий запуск');
    }

    public static function notCalled(): ItemReason
    {
        return new ItemReason(self::NOT_CALLED, 'Не отправлена в ИИ-сервис: обращения в этом запуске прекращены после ошибки сервиса');
    }

    public static function requestRejected(): ItemReason
    {
        return new ItemReason(self::REQUEST_REJECTED, 'ИИ-сервис отклонил запрос по этой записи');
    }

    public static function refused(): ItemReason
    {
        return new ItemReason(self::REFUSED, 'ИИ-сервис отказался отвечать по этой записи');
    }

    /**
     * @param string $check text of the failed check (contract, 5.4)
     */
    public static function invalidAnswer(string $check): ItemReason
    {
        return new ItemReason(self::INVALID_ANSWER, 'Ответ ИИ не прошёл проверку: '.$check);
    }

    public static function wouldAsk(): ItemReason
    {
        return new ItemReason(self::WOULD_ASK, 'Пробный запуск: запись ушла бы в ИИ-сервис, обращения не было');
    }

    public static function dailyLimitReached(int $limit): CollectionWarning
    {
        return new CollectionWarning('ai_daily_limit_reached', \sprintf('Исчерпан суточный лимит обращений к ИИ (%d)', $limit));
    }

    public static function invalidAnswers(int $count): CollectionWarning
    {
        return new CollectionWarning('ai_invalid_answers', \sprintf('Ответы ИИ не прошли проверку %d раз за запуск', $count));
    }
}
