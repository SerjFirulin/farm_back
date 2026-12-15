<?php

declare(strict_types=1);

namespace App\Tests\Unit\ContentCollection;

use App\Catalog\Application\ContentCollection\LeagueAnswer;
use App\Catalog\Application\ContentCollection\LeagueBlock;
use App\Catalog\Application\ContentCollection\LeagueBlockCheck;
use App\Shared\Domain\LocalizedText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks of the league block of an answer of the AI service (T-166, К2.2; document analyst, 4.4; contract, 5.3, 5.4):
 * the start counts only with a quote of the record that names the date, the time and the time zone, Moscow time is
 * computed by the code.
 */
final class LeagueBlockCheckTest extends TestCase
{
    private const string SOURCE = "Diablo IV Season 17 — What You Need to Know\nSeason 17 begins on the realms starting January 21, 2027 at 10:00 a.m. PST. Prepare your heroes for the new questline.";

    private const string OLD_RU = "🔥 Сезон 16 Diablo IV\nСтарт 1 декабря в 20:30 по Москве.\nОфициальный сайт: https://diablo4.blizzard.com";

    public function testTheStartIsConvertedToMoscowTimeWithTheDaylightSavingTimeOfItsDate(): void
    {
        $winter = self::check(self::block());
        self::assertNull($winter->failedCheck);
        self::assertSame(['2027-01-21', '21:00'], [$winter->block?->start?->moscowDate, $winter->block?->start?->moscowTime], 'PST is UTC-8: 18:00 UTC.');

        $december = LeagueBlockCheck::block(self::block(['start' => self::start('2026-12-01', '09:30', 'America/Los_Angeles', 'starting December 1, 2026 at 9:30 a.m. PT')]), 'The season starts starting December 1, 2026 at 9:30 a.m. PT on all platforms.', new \DateTimeImmutable('2026-11-20T18:00:00+00:00'));
        self::assertSame('2026-12-01 20:30', $december->block?->start?->moscowMoment(), 'The example of the card diablo-4: 17:30 UTC.');

        $summer = LeagueBlockCheck::block(self::block(['start' => self::start('2026-07-10', '10:00', 'America/Los_Angeles', 'July 10 at 10 a.m. Pacific')]), 'The league launches July 10 at 10 a.m. Pacific time.', new \DateTimeImmutable('2026-07-01T00:00:00+00:00'));
        self::assertSame('2026-07-10 20:00', $summer->block?->start?->moscowMoment(), 'PDT is UTC-7 in July.');

        $russian = LeagueBlockCheck::block(self::block(['start' => self::start('2026-12-12', '22:00', 'Europe/Moscow', 'старт 12 декабря в 22:00 по МСК')]), 'Новая лига: старт 12 декабря в 22:00 по МСК, ждём всех.', new \DateTimeImmutable('2026-12-10T00:00:00+00:00'));
        self::assertSame('2026-12-12 22:00', $russian->block?->start?->moscowMoment());
    }

    public function testABlockWithoutAnExactStartIsNoError(): void
    {
        self::assertSame([LeagueBlock::NONE, false], [self::check(null)->block?->event, self::check(null)->block?->hasStart()]);
        $approximate = self::check(self::block(['start' => null]));
        self::assertSame([null, false], [$approximate->failedCheck, $approximate->block?->hasStart()], 'Only an approximate date, like "early February".');
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidBlocks')]
    public function testTheFirstFailedCheckIsTheResult(array $override, string $check): void
    {
        self::assertSame($check, self::check(self::block($override))->failedCheck);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidBlocks(): iterable
    {
        $quote = 'starting January 21, 2027 at 10:00 a.m. PST';

        yield 'unknown event' => [['event' => 'restart'], 'league_schema'];
        yield 'no name of a league' => [['name' => null], 'league_schema'];
        yield 'a link in the name' => [['name' => 'Season 17 https://evil.test'], 'league_schema'];
        yield 'a tag in the name' => [['name' => '<b>Season 17</b>'], 'league_schema'];
        yield 'a key too many in the start' => [['start' => ['extra' => 'x'] + self::start('2027-01-21', '10:00', 'America/Los_Angeles', $quote)], 'league_schema'];
        yield 'a number instead of a string' => [['start' => ['time' => 10] + self::start('2027-01-21', '10:00', 'America/Los_Angeles', $quote)], 'league_schema'];
        yield 'a key too many in the block' => [['links' => []], 'league_schema'];
        yield 'a date that does not exist' => [['start' => self::start('2027-02-30', '10:00', 'America/Los_Angeles', $quote)], 'start_format'];
        yield 'an hour out of the day' => [['start' => self::start('2027-01-21', '24:00', 'America/Los_Angeles', $quote)], 'start_format'];
        yield 'a time zone out of the list' => [['start' => self::start('2027-01-21', '10:00', 'Europe/London', $quote)], 'start_format'];
        yield 'a quote that is not in the record' => [['start' => self::start('2027-01-21', '10:00', 'America/Los_Angeles', 'starting January 21, 2027 at 10:00 a.m. sharp PST')], 'quote_not_found'];
        yield 'a quote too short' => [['start' => self::start('2027-01-21', '10:00', 'America/Los_Angeles', '10:00')], 'quote_not_found'];
        yield 'another day than the quote' => [['start' => self::start('2027-01-22', '10:00', 'America/Los_Angeles', $quote)], 'quote_mismatch'];
        yield 'another hour than the quote' => [['start' => self::start('2027-01-21', '22:00', 'America/Los_Angeles', $quote)], 'quote_mismatch'];
        yield 'another month than the quote' => [['start' => self::start('2027-02-21', '10:00', 'America/Los_Angeles', $quote)], 'quote_mismatch'];
        yield 'another time zone than the record' => [['start' => self::start('2027-01-21', '10:00', 'America/New_York', $quote)], 'timezone_mismatch'];
    }

    public function testTheTimeZoneMustStandNearTheQuoteAndUtcWithAnOffsetIsNotUtc(): void
    {
        $far = 'Season 18 begins on March 3, 2027 at 18:00. '.str_repeat('Many more details follow here. ', 5).'All times are UTC.';
        self::assertSame('timezone_mismatch', LeagueBlockCheck::block(self::block(['start' => self::start('2027-03-03', '18:00', 'UTC', 'March 3, 2027 at 18:00')]), $far, new \DateTimeImmutable('2027-02-20T00:00:00+00:00'))->failedCheck);

        $offset = 'Season 18 begins on March 3, 2027 at 18:00 UTC+3 for everyone.';
        self::assertSame('timezone_mismatch', LeagueBlockCheck::block(self::block(['start' => self::start('2027-03-03', '18:00', 'UTC', 'March 3, 2027 at 18:00 UTC+3')]), $offset, new \DateTimeImmutable('2027-02-20T00:00:00+00:00'))->failedCheck);
    }

    public function testTheStartMustBeNearTheTimeOfTheRecord(): void
    {
        $published = new \DateTimeImmutable('2026-12-15T00:00:00+00:00');
        $text = 'Season 9 begins July 1, 2027 at 10:00 a.m. PDT and Season 8 started December 10, 2026 at 10:00 a.m. PST.';

        self::assertSame('start_range', LeagueBlockCheck::block(self::block(['start' => self::start('2027-07-01', '10:00', 'America/Los_Angeles', 'July 1, 2027 at 10:00 a.m. PDT')]), $text, $published)->failedCheck, 'More than 180 days after the record.');
        self::assertSame('start_range', LeagueBlockCheck::block(self::block(['start' => self::start('2026-12-10', '10:00', 'America/Los_Angeles', 'December 10, 2026 at 10:00 a.m. PST')]), $text, $published)->failedCheck, 'More than 3 days before the record.');
    }

    public function testTheAnswerAboutTheLeagueHasExactlyItsKeys(): void
    {
        $published = new \DateTimeImmutable('2027-01-14T18:00:00+00:00');

        self::assertSame(['schema', 'schema', 'schema'], [
            LeagueBlockCheck::answer('The season starts soon.', self::SOURCE, $published)->failedCheck,
            LeagueBlockCheck::answer((string) json_encode(['league' => null, 'note' => null, 'verdict' => 'publish']), self::SOURCE, $published)->failedCheck,
            LeagueBlockCheck::answer((string) json_encode(['league' => null, 'note' => str_repeat('x', 201)]), self::SOURCE, $published)->failedCheck,
        ]);

        $answer = LeagueBlockCheck::answer("```json\n".json_encode(['league' => self::block(), 'note' => 'PST in the record'])."\n```", self::SOURCE, $published);
        self::assertSame([null, 'PST in the record', 'Season 17'], [$answer->failedCheck, $answer->note, $answer->block?->name]);
    }

    public function testTheDescriptionOfANewLeagueKeepsTheLinksAndTheFormOfTheCard(): void
    {
        $old = new LocalizedText(['ru' => self::OLD_RU, 'en' => "🔥 Diablo IV Season 16\nStarts on December 1.\nOfficial site: https://diablo4.blizzard.com"]);

        self::assertTrue(self::description(self::ruDescription(), self::enDescription(), $old));
        self::assertFalse(self::description(self::ruDescription().' Подробнее: https://evil.test', self::enDescription(), $old), 'A new link.');
        self::assertFalse(self::description(str_replace('https://diablo4.blizzard.com', 'сайт игры', self::ruDescription()), self::enDescription(), $old), 'A link of the business is lost.');
        self::assertFalse(self::description(self::ruDescription().' Чат: t.me/diablo', self::enDescription(), $old), 'A link without a scheme.');
        self::assertFalse(self::description(substr(self::ruDescription(), 5), self::enDescription(), $old), 'The first line does not start with the fire.');
        self::assertFalse(self::description(str_replace('Сезон 17', 'Новый сезон', self::ruDescription()), self::enDescription(), $old), 'The first line does not name the league.');
        self::assertFalse(self::description("🔥 Сезон 17\nКоротко. https://diablo4.blizzard.com", self::enDescription(), $old), 'Too short.');
        self::assertFalse(self::description(self::ruDescription().' **Важно**', self::enDescription(), $old), 'Markdown.');
        self::assertFalse(self::description(self::ruDescription(), self::enDescription().' Season 17 begins on the realms starting January 21, 2027.', $old), '9 words in a row of the record.');
        self::assertFalse(self::description(self::ruDescription(), str_replace('Diablo IV Season 17', 'Diablo IV: the 17th season', self::enDescription()), $old), 'The English line names the league in the original.');
    }

    public function testTheLeagueOfTheCardIsNamedInTheFirstLineOfItsDescription(): void
    {
        $card = new LocalizedText(['ru' => "🔥 Лига Dawn of the Hunt\nСтарт 12 декабря", 'en' => "🔥 Dawn of the Hunt\nStarts on December 12"]);

        self::assertTrue(LeagueBlockCheck::namesLeagueOf('dawn of the  hunt', $card));
        self::assertFalse(LeagueBlockCheck::namesLeagueOf('Rise of the Abyssal', $card));
        self::assertFalse(LeagueBlockCheck::namesLeagueOf('Starts on December 12', $card), 'Only the first line.');
        self::assertFalse(LeagueBlockCheck::namesLeagueOf('Dawn of the Hunt', null));
    }

    /**
     * @param array<string, mixed>|null $block
     */
    private static function check(?array $block): LeagueAnswer
    {
        return LeagueBlockCheck::block($block, self::SOURCE, new \DateTimeImmutable('2027-01-14T18:00:00+00:00'));
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private static function block(array $override = []): array
    {
        return array_replace([
            'event' => 'announce',
            'name' => 'Season 17',
            'start' => self::start('2027-01-21', '10:00', 'America/Los_Angeles', 'starting January 21, 2027 at 10:00 a.m. PST'),
            'card_description' => ['ru' => self::ruDescription(), 'en' => self::enDescription()],
        ], $override);
    }

    /**
     * @return array{date: string, time: string, timezone: string, quote: string}
     */
    private static function start(string $date, string $time, string $timezone, string $quote): array
    {
        return ['date' => $date, 'time' => $time, 'timezone' => $timezone, 'quote' => $quote];
    }

    private static function description(string $ru, string $en, LocalizedText $old): bool
    {
        $block = self::check(self::block(['card_description' => ['ru' => $ru, 'en' => $en]]))->block;
        self::assertNotNull($block);

        return LeagueBlockCheck::descriptionPasses($block, $old, self::SOURCE);
    }

    public static function ruDescription(): string
    {
        return "🔥 Сезон 17 Diablo IV\n"
            ."Новый сезон открывается 21 января в 21:00 по Москве. Героев ждёт новая сюжетная цепочка, свежие уникальные предметы и пересмотренный баланс классов.\n\n"
            ."Самое время собрать отряд и пройти сезонное путешествие с первого дня.\n"
            .'Официальный сайт: https://diablo4.blizzard.com';
    }

    public static function enDescription(): string
    {
        return "🔥 Diablo IV Season 17\n"
            ."The new season opens on January 21 at 21:00 Moscow time. Heroes get a fresh story chain, new unique items and a reworked class balance.\n\n"
            ."A good moment to gather a party and walk the seasonal journey from day one.\n"
            .'Official site: https://diablo4.blizzard.com';
    }
}
