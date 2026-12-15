<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\ContentCollection\Domain\Model\CollectionWarning;
use App\ContentCollection\Domain\Model\ItemChange;
use App\ContentCollection\Domain\Model\ItemReason;
use App\ContentCollection\Domain\Model\SectionReason;

/**
 * Codes and texts of the section "leagues" (T-166, contract, 2.2, 2.4, 2.5, 3.3), word for word.
 */
final class LeagueReasons
{
    public const string CARD_UNCHANGED = 'card_unchanged';
    public const string NO_START_TIME = 'no_start_time';
    public const string MANUAL_VALUE_DIFFERS = 'manual_value_differs';
    public const string CARD_CHANGED_RECENTLY = 'card_changed_recently';

    public static function cardUnchanged(): ItemReason
    {
        return new ItemReason(self::CARD_UNCHANGED, 'Без изменений: в карточке те же дата и время');
    }

    public static function noStartTime(): ItemReason
    {
        return new ItemReason(self::NO_START_TIME, 'В записи нет точной даты и времени старта с часовым поясом');
    }

    public static function manualValueDiffers(): ItemReason
    {
        return new ItemReason(self::MANUAL_VALUE_DIFFERS, 'В карточке значение, введённое вручную, источник указывает другое — проверьте. Карточка не изменена');
    }

    public static function cardChangedRecently(): ItemReason
    {
        return new ItemReason(self::CARD_CHANGED_RECENTLY, 'Карточка уже менялась разделом за последние 24 часа: запись будет рассмотрена в следующий запуск');
    }

    public static function noCards(): SectionReason
    {
        return new SectionReason('no_cards', 'Нет ни одной карточки лиги, которую можно менять, подробности в предупреждениях');
    }

    public static function cardChangedRecentlyWarning(string $gameName): CollectionWarning
    {
        return new CollectionWarning(self::CARD_CHANGED_RECENTLY, \sprintf('Карточка «%s» уже менялась за последние 24 часа, а источник снова сообщает другие дату или время', $gameName));
    }

    public static function cardNotFound(string $gameName): CollectionWarning
    {
        return new CollectionWarning('card_not_found', \sprintf('%s: нет карточки лиги (группа вида «Карточки» с одной карточкой)', $gameName));
    }

    public static function cardInactive(string $gameName): CollectionWarning
    {
        return new CollectionWarning('card_inactive', \sprintf('%s: карточка или её группа выключены администратором, карточка не меняется', $gameName));
    }

    public static function noNewsForLeague(): CollectionWarning
    {
        return new CollectionWarning('no_news_for_league', 'Новости об этой лиге нет');
    }

    public static function cardNotVisible(): CollectionWarning
    {
        return new CollectionWarning('card_not_visible', 'Размещение карточки истекло: карточка не видна на сайте');
    }

    public static function openingDate(?string $before, ?string $after): ItemChange
    {
        return new ItemChange('opening_date', 'Дата открытия (МСК)', $before, $after);
    }

    public static function openingTime(?string $before, ?string $after): ItemChange
    {
        return new ItemChange('opening_time', 'Время открытия (МСК)', $before, $after);
    }

    public static function descriptionRu(?string $before, ?string $after): ItemChange
    {
        return new ItemChange('description_ru', 'Описание RU', $before, $after);
    }

    public static function descriptionEn(?string $before, ?string $after): ItemChange
    {
        return new ItemChange('description_en', 'Описание EN', $before, $after);
    }
}
