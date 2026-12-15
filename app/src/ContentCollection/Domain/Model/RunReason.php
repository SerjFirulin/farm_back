<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * Reason of a whole run that did not execute its sections normally. The texts are part of the API contract.
 */
enum RunReason: string
{
    case AlreadyRunning = 'already_running';
    case CollectionDisabled = 'collection_disabled';
    case AllSectionsDisabled = 'all_sections_disabled';
    case Abandoned = 'abandoned';
    case InternalError = 'internal_error';

    public function text(?int $blockingRunId): string
    {
        return match ($this) {
            self::AlreadyRunning => \sprintf('Пропущен: идёт запуск №%d', $blockingRunId ?? 0),
            self::CollectionDisabled => 'Сбор контента выключен',
            self::AllSectionsDisabled => 'Все разделы выключены',
            self::Abandoned => 'Запуск не завершился за 30 минут: процесс был остановлен или перезапущен',
            self::InternalError => 'Внутренняя ошибка запуска, подробности в журнале сервера',
        };
    }
}
