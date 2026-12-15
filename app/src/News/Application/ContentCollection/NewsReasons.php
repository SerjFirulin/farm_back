<?php

declare(strict_types=1);

namespace App\News\Application\ContentCollection;

use App\ContentCollection\Domain\Model\ItemReason;

/**
 * Reasons of the records of the section "news" (T-166, contract, 2.3), word for word.
 */
final class NewsReasons
{
    public const string DUPLICATE_SOURCE_URL = 'duplicate_source_url';
    public const string SAME_EVENT = 'same_event';
    public const string GAME_HIDDEN = 'game_hidden';
    public const string FUTURE_DATED = 'future_dated';
    public const string INVALID_ITEM = 'invalid_item';
    public const string NOT_NEWS_FILTER = 'not_news_filter';
    public const string TOO_SHORT = 'too_short';
    public const string LIMIT_GAME_DAY = 'limit_game_day';
    public const string AI_SKIPPED = 'ai_skipped';

    /** Skip reason of the AI service => its words in the reason "ai_skipped". */
    private const array SKIP_TEXTS = [
        'not_news' => 'не новость',
        'hotfix' => 'только исправления ошибок',
        'not_official' => 'не официальное сообщение',
        'no_event_date' => 'нет даты события',
        'uncertain' => 'нет уверенности',
        'wrong_game' => 'запись о другой игре',
    ];

    public static function duplicateSourceUrl(int $newsId): ItemReason
    {
        return new ItemReason(self::DUPLICATE_SOURCE_URL, \sprintf('Уже есть новость с тем же адресом источника (№%d)', $newsId));
    }

    public static function sameEvent(int $newsId): ItemReason
    {
        return new ItemReason(self::SAME_EVENT, \sprintf('ИИ: то же событие, что в новости №%d', $newsId));
    }

    public static function gameHidden(): ItemReason
    {
        return new ItemReason(self::GAME_HIDDEN, 'Игры нет в каталоге или она скрыта: запись будет рассмотрена, когда игра станет видна');
    }

    public static function futureDated(): ItemReason
    {
        return new ItemReason(self::FUTURE_DATED, 'Время публикации у источника в будущем: запись будет рассмотрена в следующий запуск');
    }

    public static function invalidItem(): ItemReason
    {
        return new ItemReason(self::INVALID_ITEM, 'Неверная запись источника: нет адреса записи или времени публикации');
    }

    public static function notNewsFilter(): ItemReason
    {
        return new ItemReason(self::NOT_NEWS_FILTER, 'Не новость по стоп-списку заголовков');
    }

    public static function tooShort(): ItemReason
    {
        return new ItemReason(self::TOO_SHORT, 'Текст записи короче 120 знаков');
    }

    public static function limitGameDay(int $limit): ItemReason
    {
        return new ItemReason(self::LIMIT_GAME_DAY, \sprintf('Лимит новостей игры за сутки (%d) исчерпан, запись будет рассмотрена в следующие сутки', $limit));
    }

    /**
     * @param string $skipReason skip reason of the answer, one of NewsAnswerCheck::SKIP_REASONS but "same_event"
     */
    public static function aiSkipped(string $skipReason): ItemReason
    {
        $text = self::SKIP_TEXTS[$skipReason] ?? throw new \InvalidArgumentException(\sprintf('Unknown skip reason "%s".', $skipReason));

        return new ItemReason(self::AI_SKIPPED, 'ИИ: не публиковать — '.$text);
    }
}
