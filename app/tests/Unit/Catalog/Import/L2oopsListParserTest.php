<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Import;

use App\Catalog\Application\Import\L2oops\L2oopsListParser;
use App\Catalog\Application\Import\L2oops\L2oopsSourceException;
use PHPUnit\Framework\TestCase;

final class L2oopsListParserTest extends TestCase
{
    private function fixture(): string
    {
        return (string) file_get_contents(__DIR__.'/../../../Fixtures/L2oops/main-page.html');
    }

    public function testMergesRepeatedAnnouncementsAndSkipsUnreadableCards(): void
    {
        $result = (new L2oopsListParser())->parse($this->fixture());

        self::assertSame(9, $result->cardCount);
        self::assertSame(['4167', '3860', '4187', '4241', '4236', '77'], array_map(static fn ($r) => $r->sourceId, $result->records));
        self::assertCount(2, $result->invalidCards);
    }

    public function testReadsFields(): void
    {
        $records = (new L2oopsListParser())->parse($this->fixture())->records;

        $scryde = $records[0];
        self::assertSame('SCRYDE.GAME', $scryde->name);
        self::assertSame('https://scryde.game', $scryde->site);
        self::assertSame('x1', $scryde->rate);
        self::assertSame(1, $scryde->rateValue);
        self::assertSame('High Five', $scryde->chronicle);
        self::assertSame('2027-01-08', $scryde->openingDate->format('Y-m-d'));
        self::assertSame('vip', $scryde->placement);
        self::assertSame(['Скоро Откроются'], $scryde->sections);

        self::assertSame(15000, $records[1]->rateValue);
        self::assertSame('premium', $records[1]->placement);
        self::assertSame('super-vip', $records[2]->placement);
    }

    public function testNameWithoutDomainHasNoSite(): void
    {
        $baza = (new L2oopsListParser())->parse($this->fixture())->records[2];

        self::assertSame('baza', $baza->name);
        self::assertNull($baza->site);
    }

    public function testSectionsOfRepeatedAnnouncementAreCollected(): void
    {
        $records = (new L2oopsListParser())->parse($this->fixture())->records;

        self::assertSame(['Бонус Старт', 'Уже Открылись'], $records[3]->sections);
    }

    public function testNonNumericRateAndBetaFlag(): void
    {
        $record = (new L2oopsListParser())->parse($this->fixture())->records[4];

        self::assertSame('GVE', $record->rate);
        self::assertNull($record->rateValue);
        self::assertTrue($record->betaTest);
        self::assertFalse((new L2oopsListParser())->parse($this->fixture())->records[0]->betaTest);
    }

    public function testMarkupInNameStaysPlainTextAndGivesNoSite(): void
    {
        $record = (new L2oopsListParser())->parse($this->fixture())->records[5];

        self::assertSame('<script>alert(1)</script>.com', $record->name);
        self::assertNull($record->site);
    }

    public function testPageWithoutCardsIsRejected(): void
    {
        $this->expectException(L2oopsSourceException::class);

        (new L2oopsListParser())->parse('<html><body><h2>Nothing</h2></body></html>');
    }
}
