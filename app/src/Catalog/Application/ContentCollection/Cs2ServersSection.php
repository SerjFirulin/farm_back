<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\Catalog\Application\Import\MonitoringCs2\Cs2GroupBlock;
use App\Catalog\Application\Import\MonitoringCs2\Cs2ImportReport;
use App\Catalog\Application\Import\MonitoringCs2\Cs2ImportRules;
use App\Catalog\Application\Import\MonitoringCs2\Cs2SkipReason;
use App\Catalog\Application\Import\MonitoringCs2\Cs2SourceException;
use App\Catalog\Application\Import\MonitoringCs2\Cs2SourceFailure;
use App\Catalog\Application\Import\MonitoringCs2\MonitoringCs2Import;
use App\ContentCollection\Application\Section\CollectionSection;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\Model\CollectedItem;
use App\ContentCollection\Domain\Model\EntityRef;
use App\ContentCollection\Domain\Model\ItemReason;
use App\ContentCollection\Domain\Model\SectionNotice;
use App\ContentCollection\Domain\Model\SectionReason;
use App\ContentCollection\Domain\Model\SectionResult;

/**
 * Section "Серверы CS2" (T-165, document analyst, 2.2): new Counter-Strike 2 servers of the first 100 of the monitoringcs2.com
 * rating, one request per run, at most 5 new servers per run, nothing in a group "new" with an ordinary placement of a VIP server.
 * The rules of data checks and duplicates are those of the manual command app:import:monitoringcs2 (the same service).
 */
final readonly class Cs2ServersSection implements CollectionSection
{
    public const string CODE = 'servers_cs2';

    public const int LIMIT_PER_RUN = 5;

    /** Records of the source rating read per run (decision of the lead in T-118: the first hundred). */
    public const int SOURCE_RECORDS = 100;

    /** New options of the filter "Режим" per run (T-166, Р3): more look like a flood of the source. */
    public const int NEW_MODES_PER_RUN = 2;

    /** Term of the standard placement of an added server (decision of the lead in T-060, document analyst С6). */
    public const int PLACEMENT_DAYS = 365;

    public function __construct(
        private MonitoringCs2Import $import,
    ) {
    }

    public function code(): string
    {
        return self::CODE;
    }

    public function name(): string
    {
        return 'Серверы CS2';
    }

    public function source(): string
    {
        return 'monitoringcs2.com';
    }

    public function position(): int
    {
        return 1;
    }

    public function limitPerRun(): int
    {
        return self::LIMIT_PER_RUN;
    }

    public function notice(): ?SectionNotice
    {
        return null;
    }

    public function collect(SectionContext $context): SectionResult
    {
        try {
            $report = $this->import->run(!$context->dryRun, self::SOURCE_RECORDS, self::PLACEMENT_DAYS, Cs2ImportRules::scheduled(self::LIMIT_PER_RUN, self::NEW_MODES_PER_RUN));
        } catch (Cs2SourceException $exception) {
            return SectionResult::failed(self::failureReason($exception->failure), $exception->getMessage());
        }

        if (null !== $report->blocked) {
            return SectionResult::skipped(self::blockReason($report->blocked));
        }

        return SectionResult::ok($report->received, $this->items($report, $context->dryRun));
    }

    /**
     * @return list<CollectedItem> in the order of the source rating
     */
    private function items(Cs2ImportReport $report, bool $dryRun): array
    {
        $items = [];

        foreach ($report->added as $item) {
            $id = $report->serverIds[$item->record->sourceId] ?? null;
            $items[] = [$item->record->sourceId, CollectedItem::added($item->record->name, $item->record->address, $item->record->sourceUrl(), null === $id ? null : EntityRef::server($id), $dryRun ? 'Был бы добавлен' : 'Добавлен')];
        }

        foreach ($report->skipped as $skipped) {
            $record = $skipped['record'];
            $items[] = [$record->sourceId, CollectedItem::skipped(
                self::itemReason($skipped['reason']),
                $record->name,
                $record->address,
                $record->sourceUrl(),
                null === $skipped['serverId'] ? null : EntityRef::server($skipped['serverId']),
                willRetry: Cs2SkipReason::NewModeLimit === $skipped['reason'] ? true : null,
            )];
        }

        foreach ($report->invalid as $sourceId) {
            $items[] = [$sourceId, CollectedItem::skipped(self::itemReason(Cs2SkipReason::InvalidData), null, $sourceId, null)];
        }

        $place = [];
        foreach ($report->sourceOrder as $index => $sourceId) {
            $place[$sourceId] ??= $index;
        }
        usort($items, static fn (array $a, array $b): int => ($place[$a[0]] ?? \PHP_INT_MAX) <=> ($place[$b[0]] ?? \PHP_INT_MAX));

        return array_map(static fn (array $item): CollectedItem => $item[1], $items);
    }

    private static function itemReason(Cs2SkipReason $reason): ItemReason
    {
        return match ($reason) {
            Cs2SkipReason::AlreadyInCatalog => new ItemReason('already_in_catalog', 'Уже в каталоге: сервер с тем же адресом ip:port'),
            Cs2SkipReason::AlreadyInCatalogSourceId => new ItemReason('already_in_catalog_source_id', 'Уже в каталоге: сервер с той же ссылкой на карточку источника (адрес мог смениться)'),
            Cs2SkipReason::DuplicateInSource => new ItemReason('duplicate_in_source', 'Повтор в ответе источника'),
            Cs2SkipReason::InvalidData => new ItemReason('invalid_data', 'Неполные или неверные данные источника: название, адрес, порт или id'),
            Cs2SkipReason::Limit => ItemReason::limit(self::LIMIT_PER_RUN),
            Cs2SkipReason::NewModeLimit => new ItemReason('new_mode_limit', \sprintf('Лимит новых вариантов фильтра «Режим» за запуск (%d) исчерпан, сервер будет рассмотрен в следующий запуск', self::NEW_MODES_PER_RUN)),
        };
    }

    private static function blockReason(Cs2GroupBlock $block): SectionReason
    {
        return match ($block) {
            Cs2GroupBlock::BusinessPlacements => new SectionReason('group_has_business_placements', 'В группе есть обычное размещение сервера бизнеса (VIP), новые серверы не добавлены, чтобы не сдвинуть его'),
            Cs2GroupBlock::GroupInactive => new SectionReason('group_inactive', 'Группа каталога для новых серверов выключена'),
            Cs2GroupBlock::NoGroup => new SectionReason('no_group', 'Нет группы каталога для новых серверов'),
        };
    }

    private static function failureReason(Cs2SourceFailure $failure): SectionReason
    {
        return match ($failure) {
            Cs2SourceFailure::Unavailable => SectionReason::sourceUnavailable(),
            Cs2SourceFailure::HttpError => SectionReason::sourceHttpError(),
            Cs2SourceFailure::InvalidResponse => SectionReason::sourceInvalidResponse(),
            Cs2SourceFailure::TooLarge => SectionReason::sourceTooLarge(),
            Cs2SourceFailure::FormatChanged => SectionReason::sourceFormatChanged(),
            Cs2SourceFailure::CatalogNotReady => SectionReason::catalogNotReady(),
        };
    }
}
