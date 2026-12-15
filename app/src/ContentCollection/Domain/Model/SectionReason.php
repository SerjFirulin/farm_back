<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * Why a section was skipped, failed or disabled. The code is stable, the text is shown on the admin screen as is.
 * Sections add their own reasons (for example, catalog group rules) with the same constructor, so the set of
 * reasons grows without changes to the framework or the screen.
 */
final readonly class SectionReason
{
    public const string FLOOD_SUSPECTED = 'flood_suspected';

    public function __construct(
        public string $code,
        public string $text,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $code) || '' === $text) {
            throw new \InvalidArgumentException(\sprintf('Invalid section reason "%s".', $code));
        }
    }

    public static function sectionDisabled(): self
    {
        return new self('section_disabled', 'Раздел выключен');
    }

    public static function catalogNotReady(): self
    {
        return new self('catalog_not_ready', 'В каталоге нет игры или шаблона характеристик для раздела');
    }

    public static function sourceUnavailable(): self
    {
        return new self('source_unavailable', 'Источник недоступен: нет ответа или истекло время ожидания');
    }

    public static function sourceHttpError(): self
    {
        return new self('source_http_error', 'Источник ответил ошибкой');
    }

    public static function sourceInvalidResponse(): self
    {
        return new self('source_invalid_response', 'Источник прислал ответ не в ожидаемом формате');
    }

    public static function sourceTooLarge(): self
    {
        return new self('source_too_large', 'Ответ источника больше допустимого размера');
    }

    public static function sourceFormatChanged(): self
    {
        return new self('source_format_changed', 'Больше половины записей источника неверные: похоже, источник изменил формат. Ничего не записано');
    }

    public static function timeBudget(): self
    {
        return new self('time_budget', 'Не хватило времени запуска (предел 10 минут)');
    }

    public static function runAbandoned(): self
    {
        return new self('run_abandoned', 'Запуск прервался, раздел не завершён');
    }

    public static function internalError(): self
    {
        return new self('internal_error', 'Внутренняя ошибка раздела, подробности в журнале сервера');
    }

    /**
     * The section switched itself off: its limit per run was reached in several runs in a row (T-166, Р2).
     */
    public static function floodSuspected(): self
    {
        return new self(self::FLOOD_SUSPECTED, '3 запуска подряд исчерпан лимит: похоже на заливку. Раздел выключен, проверьте добавленное и включите');
    }
}
