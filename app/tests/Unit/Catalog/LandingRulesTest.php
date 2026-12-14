<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog;

use App\Catalog\Domain\Model\CatalogDay;
use App\Catalog\Domain\Model\OpeningSection;
use App\Catalog\Domain\Model\RateGroup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * T-122: rate groups and sections of the openings page (analyst document, sections 3.1, 3.2 and 4.1).
 */
final class LandingRulesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?RateGroup}>
     */
    public static function rates(): iterable
    {
        yield 'x1' => ['x1', RateGroup::X1];
        yield 'x2' => ['x2', RateGroup::X2ToX10];
        yield 'x10' => ['x10', RateGroup::X2ToX10];
        yield 'x11' => ['x11', RateGroup::X11ToX100];
        yield 'x15' => ['x15', RateGroup::X11ToX100];
        yield 'x100' => ['x100', RateGroup::X11ToX100];
        yield 'x101' => ['x101', RateGroup::X101ToX9999];
        yield 'x300' => ['x300', RateGroup::X101ToX9999];
        yield 'x1000' => ['x1000', RateGroup::X101ToX9999];
        yield 'x1k' => ['x1k', RateGroup::X101ToX9999];
        yield 'x9999' => ['x9999', RateGroup::X101ToX9999];
        yield 'x10k' => ['x10k', RateGroup::X10kPlus];
        yield 'x10000' => ['x10000', RateGroup::X10kPlus];
        yield 'x50k' => ['x50k', RateGroup::X10kPlus];
        yield 'gve' => ['gve', null];
        yield 'x0' => ['x0', null];
        yield 'x0k' => ['x0k', null];
        yield 'x1-5' => ['x1-5', null];
        yield 'x10-x50' => ['x10-x50', null];
        yield 'multi' => ['multi', null];
        yield 'X1' => ['X1', null];
        yield 'x' => ['x', null];
        yield 'x1 trailing newline' => ["x1\n", null];
        yield 'too long' => ['x1234567890', null];
    }

    #[DataProvider('rates')]
    public function testRateGroupOfValue(string $value, ?RateGroup $group): void
    {
        self::assertSame($group, RateGroup::ofValue($value));
    }

    public function testGroupNames(): void
    {
        self::assertSame(['ru' => 'Хай-рейт x101–x9999', 'en' => 'High Rate x101–x9999'], RateGroup::X101ToX9999->name()->toArray());
    }

    /**
     * @return iterable<string, array{int, ?OpeningSection}>
     */
    public static function days(): iterable
    {
        yield 'T-8' => [-8, null];
        yield 'T-7' => [-7, OpeningSection::RecentlyOpened];
        yield 'T-1' => [-1, OpeningSection::RecentlyOpened];
        yield 'T' => [0, OpeningSection::Today];
        yield 'T+1' => [1, OpeningSection::Next7Days];
        yield 'T+7' => [7, OpeningSection::Next7Days];
        yield 'T+8' => [8, OpeningSection::Later];
        yield 'T+400' => [400, OpeningSection::Later];
    }

    #[DataProvider('days')]
    public function testOpeningSectionOfDate(int $days, ?OpeningSection $section): void
    {
        $today = CatalogDay::fromDate('2026-12-14');

        self::assertSame($section, OpeningSection::of($today->modify(\sprintf('%+d days', $days)), $today));
    }

    public function testSectionsAcrossMonthAndDaylightSavingBoundaries(): void
    {
        self::assertSame(OpeningSection::Next7Days, OpeningSection::of(new \DateTimeImmutable('2027-01-03', new \DateTimeZone('Europe/Berlin')), CatalogDay::fromDate('2026-12-31')));
        self::assertSame(OpeningSection::Later, OpeningSection::of(CatalogDay::fromDate('2027-04-05'), CatalogDay::fromDate('2027-03-28')));
    }

    public function testDayIsTheMoscowDate(): void
    {
        self::assertSame('2026-12-14', CatalogDay::date(new \DateTimeImmutable('2026-12-14 20:59:59', new \DateTimeZone('UTC')))->format('Y-m-d'));
        self::assertSame('2026-12-15', CatalogDay::date(new \DateTimeImmutable('2026-12-14 21:00:00', new \DateTimeZone('UTC')))->format('Y-m-d'));
        self::assertSame('2026-12-15', CatalogDay::date(new \DateTimeImmutable('2026-12-14 16:30:00', new \DateTimeZone('America/New_York')))->format('Y-m-d'));
    }

    public function testNextDayStartsAtMoscowMidnight(): void
    {
        $now = new \DateTimeImmutable('2026-12-14 20:59:00', new \DateTimeZone('UTC'));

        self::assertSame(60, CatalogDay::nextStart($now)->getTimestamp() - $now->getTimestamp());
        self::assertSame('2026-12-14T21:00:00+00:00', CatalogDay::nextStart(new \DateTimeImmutable('2026-12-14 03:00:00', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame('2026-12-13T21:00:00+00:00', CatalogDay::start(new \DateTimeImmutable('2026-12-14 03:00:00', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
    }
}
