<?php

declare(strict_types=1);

namespace App\Tests\Unit\ContentCollection;

use App\ContentCollection\Application\Ai\AiJson;
use App\ContentCollection\Application\Ai\AnswerText;
use App\News\Application\ContentCollection\NewsAnswerCheck;
use App\Shared\Domain\Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The answer of the AI service about a news record is untrusted: only an answer that passes every check of the contract
 * becomes a news, the first failed check is reported (T-166, document analyst, 3.4; contract, 5.2, 5.4; К3.1).
 */
final class NewsAnswerCheckTest extends TestCase
{
    public const string SOURCE = 'Grinding Gear Games announced that the new league of Path of Exile 2 launches on December 12 at 11:00 a.m. PST with new mechanics, new unique items and a rework of the Monk class.';

    private const string RU_CONTENT = "Разработчики Path of Exile 2 назвали дату старта следующей лиги. Игроков ждут свежие механики, новые уникальные предметы и переработка класса Monk (Монах).\n\nЗапуск назначен на 12 декабря, 22:00 по Москве. Подробности о наградах студия обещает раскрыть ближе к старту.";
    private const string EN_CONTENT = "The studio behind Path of Exile 2 has named the start of its next league. Players can expect fresh mechanics, more unique items and reworked Monk gameplay.\n\nThe launch is set for December 12, 22:00 Moscow time (UTC+3). More about the rewards should follow closer to the start.";

    public function testAnswerThatPassesEveryCheckIsPublished(): void
    {
        $answer = NewsAnswerCheck::check(self::answer(), [49], self::SOURCE, true);

        self::assertNull($answer->failedCheck);
        self::assertSame('Path of Exile 2: новая лига стартует 12 декабря', $answer->content?->title->in(Locale::Ru));
        self::assertSame(self::EN_CONTENT, $answer->content->content->in(Locale::En));
        self::assertSame(['league_announce', ['event' => 'announce'], null], [$answer->kind, $answer->league, $answer->note]);
    }

    public function testOneJsonWrapperIsAllowedAndTextAroundIsNot(): void
    {
        self::assertNull(NewsAnswerCheck::check("```json\n".self::answer()."\n```", [], self::SOURCE, true)->failedCheck);
        self::assertSame('schema', NewsAnswerCheck::check('Here is the news: '.self::answer(), [], self::SOURCE, true)->failedCheck);
        self::assertSame('schema', NewsAnswerCheck::check(self::answer().' Done.', [], self::SOURCE, true)->failedCheck);
        self::assertSame('schema', NewsAnswerCheck::check('{"verdict": "publish", "cut', [], self::SOURCE, true)->failedCheck);
    }

    public function testTheLeagueBlockIsKeptOnlyForGamesWithACard(): void
    {
        self::assertNull(NewsAnswerCheck::check(self::answer(), [], self::SOURCE, false)->league, 'Counter-Strike 2 and Lineage 2 have no card.');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function answersNotByTheSchema(): iterable
    {
        yield 'extra key' => [['url' => 'https://example.test']];
        yield 'unknown verdict' => [['verdict' => 'maybe']];
        yield 'unknown kind' => [['kind' => 'rumour']];
        yield 'reason with publish' => [['skip_reason' => 'not_news']];
        yield 'texts with skip' => [['verdict' => 'skip', 'skip_reason' => 'not_news']];
        yield 'unknown skip reason' => [['verdict' => 'skip', 'skip_reason' => 'boring', 'ru' => null, 'en' => null]];
        yield 'same event without id' => [['verdict' => 'skip', 'skip_reason' => 'same_event', 'ru' => null, 'en' => null]];
        yield 'id not an integer' => [['same_event_news_id' => '49']];
        yield 'long note' => [['note' => str_repeat('a', 201)]];
        yield 'league as a list' => [['league' => [1, 2]]];
        yield 'text not a string' => [['ru' => ['title' => 1, 'short_description' => 'x', 'content' => 'y']]];
        yield 'missing text' => [['en' => ['title' => 'Path of Exile 2: a new league', 'content' => self::EN_CONTENT]]];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('answersNotByTheSchema')]
    public function testAnswerNotByTheSchema(array $override): void
    {
        self::assertSame('schema', NewsAnswerCheck::check(self::answer($override), [49], self::SOURCE, true)->failedCheck);
    }

    public function testMissingKeyAndTooDeepAnswerAreNotByTheSchema(): void
    {
        $answer = json_decode(self::answer(), true);
        self::assertIsArray($answer);
        unset($answer['note']);
        self::assertSame('schema', NewsAnswerCheck::check((string) json_encode($answer), [], self::SOURCE, true)->failedCheck);

        self::assertNull(AiJson::object('{"a":{"b":{"c":{"d":{"e":{"f":{"g":1}}}}}}}'), 'Seven levels of nesting.');
        self::assertNotNull(AiJson::object('{"a":{"b":{"c":{"d":{"e":{"f":1}}}}}}'), 'Six levels.');
    }

    public function testSameEventIsTakenOnlyFromThePassedList(): void
    {
        $same = NewsAnswerCheck::check(self::answer(['same_event_news_id' => 49]), [49, 50], self::SOURCE, true);
        self::assertSame([49, null, null], [$same->sameEventNewsId, $same->content, $same->failedCheck]);

        $skipped = NewsAnswerCheck::check(self::answer(['verdict' => 'skip', 'skip_reason' => 'same_event', 'same_event_news_id' => 50, 'ru' => null, 'en' => null]), [49, 50], self::SOURCE, true);
        self::assertSame(50, $skipped->sameEventNewsId);

        self::assertSame('same_event_unknown', NewsAnswerCheck::check(self::answer(['same_event_news_id' => 7]), [49, 50], self::SOURCE, true)->failedCheck);
    }

    public function testSkipKeepsTheReasonAndTheNote(): void
    {
        $answer = NewsAnswerCheck::check(self::answer(['verdict' => 'skip', 'skip_reason' => 'hotfix', 'ru' => null, 'en' => null, 'note' => 'Only bug fixes.']), [], self::SOURCE, true);

        self::assertSame(['hotfix', 'Only bug fixes.', null], [$answer->skipReason, $answer->note, $answer->content]);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function textsThatFailAcheck(): iterable
    {
        $ru = self::ruTexts();
        $en = self::enTexts();

        yield 'empty title' => ['empty', ['ru' => ['title' => '   '] + $ru]];
        yield 'short title' => ['length', ['en' => ['title' => 'PoE 2'] + $en]];
        yield 'long content' => ['length', ['ru' => ['content' => str_repeat('Длинный текст новости. ', 120)] + $ru]];
        yield 'script tag' => ['markup', ['en' => ['content' => self::EN_CONTENT."\n\n<script>alert(1)</script>"] + $en]];
        yield 'entity' => ['markup', ['en' => ['content' => self::EN_CONTENT.' &lt;b&gt;'] + $en]];
        yield 'bold' => ['markup', ['ru' => ['short_description' => 'Новая лига стартует **12 декабря** в 22:00 по Москве.'] + $ru]];
        yield 'heading' => ['markup', ['ru' => ['content' => "# Заголовок\n".self::RU_CONTENT] + $ru]];
        yield 'markdown link' => ['markup', ['en' => ['short_description' => 'The new league starts on [December 12](note) at 22:00.'] + $en]];
        yield 'tab' => ['markup', ['en' => ['short_description' => "The new league starts\ton December 12 at 22:00."] + $en]];
        yield 'invisible character' => ['markup', ['ru' => ['title' => "Path of Exile 2: новая\u{200B} лига 12 декабря"] + $ru]];
        yield 'web address' => ['link', ['en' => ['content' => self::EN_CONTENT.' Read more at www.pathofexile.com.'] + $en]];
        yield 'http' => ['link', ['ru' => ['content' => self::RU_CONTENT.' Подробнее: https://example.test'] + $ru]];
        yield 'telegram' => ['link', ['ru' => ['short_description' => 'Новая лига стартует 12 декабря, подробности в t.me/channel.'] + $ru]];
        yield 'e-mail' => ['link', ['en' => ['short_description' => 'The new league starts on December 12, write to news@example.test.'] + $en]];
        yield 'russian text in english' => ['lang_ru', ['ru' => ['content' => self::EN_CONTENT] + $ru]];
        yield 'russian title without a russian word' => ['lang_ru', ['ru' => ['title' => 'Path of Exile 2: 0.4 on 12.12'] + $ru]];
        yield 'english text in russian' => ['lang_en', ['en' => ['content' => self::RU_CONTENT] + $en]];
        yield 'same titles' => ['same_text', ['ru' => ['title' => 'Path of Exile 2: Dawn of the Hunt, лиги 0.4'] + $ru, 'en' => ['title' => 'Path of Exile 2: Dawn of the Hunt, лиги 0.4'] + $en]];
        yield 'nine words of the source' => ['copy_8_words', ['en' => ['content' => self::EN_CONTENT.' Grinding Gear Games announced that the new league of Path of Exile 2 is coming.'] + $en]];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('textsThatFailAcheck')]
    public function testTextThatFailsACheck(string $check, array $override): void
    {
        self::assertSame($check, NewsAnswerCheck::check(self::answer($override), [], self::SOURCE, true)->failedCheck);
    }

    public function testEightWordsOfTheSourceInARowAreAllowed(): void
    {
        self::assertFalse(AnswerText::copiesSource('As GGG says, "the new league of Path of Exile 2" arrives.', self::SOURCE));
        self::assertTrue(AnswerText::copiesSource('THE NEW, league of path of exile 2 — launches on!', self::SOURCE), 'Case and punctuation do not matter.');
    }

    public function testParagraphsAreNoMarkup(): void
    {
        self::assertFalse(AnswerText::hasMarkup("Абзац один.\n\nАбзац два: место #1 в рейтинге, 🔥 и «кавычки»."));
        self::assertFalse(AnswerText::hasLink('Patch 1.2.3 adds 2 maps; the score was 16:14.'));
    }

    /**
     * @param array<string, mixed> $override
     */
    public static function answer(array $override = []): string
    {
        return (string) json_encode([
            'verdict' => 'publish',
            'skip_reason' => null,
            'same_event_news_id' => null,
            'kind' => 'league_announce',
            'ru' => self::ruTexts(),
            'en' => self::enTexts(),
            'league' => ['event' => 'announce'],
            'note' => null,
            ...$override,
        ], \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array{title: string, short_description: string, content: string}
     */
    public static function ruTexts(): array
    {
        return [
            'title' => 'Path of Exile 2: новая лига стартует 12 декабря',
            'short_description' => 'Новая лига Path of Exile 2 стартует 12 декабря в 22:00 по Москве.',
            'content' => self::RU_CONTENT,
        ];
    }

    /**
     * @return array{title: string, short_description: string, content: string}
     */
    public static function enTexts(): array
    {
        return [
            'title' => 'Path of Exile 2: the next league starts on December 12',
            'short_description' => 'The next Path of Exile 2 league starts on December 12 at 22:00 Moscow time.',
            'content' => self::EN_CONTENT,
        ];
    }
}
