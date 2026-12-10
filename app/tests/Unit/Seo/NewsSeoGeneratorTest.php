<?php

declare(strict_types=1);

namespace App\Tests\Unit\Seo;

use App\Seo\Application\Public\NewsSeoGenerator;
use App\Shared\Domain\Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NewsSeoGeneratorTest extends TestCase
{
    /**
     * Examples 1-8 of the SEO rule; example 9 (no translation) is in the functional SeoTest.
     */
    #[DataProvider('examples')]
    public function testExamples(Locale $locale, string $title, ?string $short, string $content, string $metaTitle, string $description, string $keywords): void
    {
        $seo = (new NewsSeoGenerator())->generate($title, $short, $content, $locale);

        self::assertSame($metaTitle, $seo->title);
        self::assertSame($description, $seo->description);
        self::assertSame($keywords, $seo->keywords);
    }

    /**
     * @return iterable<string, array{Locale, string, string|null, string, string, string, string}>
     */
    public static function examples(): iterable
    {
        yield '1: ru, short description extended with text' => [
            Locale::Ru,
            'Каталог открыт',
            'Добавили первые серверы Lineage 2.',
            "Демо-новость для проверки фронта.\nВторая строка текста.",
            'Каталог открыт — новости игровых серверов',
            'Добавили первые серверы Lineage 2. Демо-новость для проверки фронта. Вторая строка текста.',
            'Каталог открыт, новости Lineage 2, новости Л2, новости игровых серверов',
        ];
        yield '2: en, same news' => [
            Locale::En,
            'Catalog is live',
            'First Lineage 2 servers added.',
            "Demo news item.\nSecond line.",
            'Catalog is live — Game Server News',
            'First Lineage 2 servers added. Demo news item. Second line.',
            'Catalog is live, Lineage 2 news, L2 news, game server news',
        ];
        yield '3: ru, long title and short description' => [
            Locale::Ru,
            'Открытие сервера Demo Aurora x3 High Five: дата старта, стартовые бонусы и расписание осад на первую неделю',
            'Рассказываем, когда откроется сервер, какие рейты выбраны и что нужно сделать до старта. Расписание осад и ограничения первой недели собрали в одной таблице, чтобы клану было проще подготовиться.',
            '<p>Текст</p>',
            'Открытие сервера Demo Aurora x3 High Five: дата старта…',
            'Рассказываем, когда откроется сервер, какие рейты выбраны и что нужно сделать до старта. Расписание осад и ограничения первой недели собрали в одной таблице…',
            'Открытие сервера Demo Aurora x3 High Five: дата старта, новости Lineage 2, новости Л2, Lineage 2 High Five, Lineage 2 x3, открытие серверов, новости игровых серверов',
        ];
        yield '4: en, long title, HTML without short description' => [
            Locale::En,
            'Demo Aurora x3 High Five server opening: start date, launch bonuses and first week siege schedule',
            null,
            '<p>The server opens on <strong>Friday</strong>.</p><p>Create an account in advance &amp; check the siege schedule for the first week.</p>',
            'Demo Aurora x3 High Five server opening: start date, launch…',
            'The server opens on Friday. Create an account in advance & check the siege schedule for the first week.',
            'Demo Aurora x3 High Five server opening: start date launch, Lineage 2 news, L2 news, Lineage 2 High Five, Lineage 2 x3, server opening, game server news',
        ];
        yield '5: ru, heading becomes a sentence' => [
            Locale::Ru,
            'Обновление сервера Demo Interlude',
            null,
            '<h2>Что изменилось</h2><p>Исправили награды за рейды и добавили подсказки для новичков.</p>',
            'Обновление сервера Demo Interlude — новости игровых серверов',
            'Что изменилось. Исправили награды за рейды и добавили подсказки для новичков.',
            'Обновление сервера Demo Interlude, новости Lineage 2, новости Л2, Lineage 2 Interlude, обновление серверов, новости игровых серверов',
        ];
        yield '6: ru, only an image in the text' => [
            Locale::Ru,
            'Итоги осады',
            null,
            '<p><img src="/siege.webp" alt="Осада"></p>',
            'Итоги осады — новости игровых серверов',
            'Итоги осады. Подробности — в новостях каталога игровых серверов.',
            'Итоги осады, новости игровых серверов',
        ];
        yield '7: en, only an image in the text' => [
            Locale::En,
            'Siege results',
            null,
            '<p><img src="/siege.webp" alt="Siege"></p>',
            'Siege results — Game Server News',
            'Siege results. Read the full story in the game server catalog news.',
            'Siege results, game server news',
        ];
        yield '8: ru, short title ending' => [
            Locale::Ru,
            'Как выбрать хроники Lineage 2 новому игроку в клане',
            null,
            'Сравниваем Interlude, High Five и Essence.',
            'Как выбрать хроники Lineage 2 новому игроку в клане — новости',
            'Сравниваем Interlude, High Five и Essence.',
            'Как выбрать хроники Lineage 2 новому игроку в клане, новости Lineage 2, новости Л2, Lineage 2 Interlude, Lineage 2 High Five, Lineage 2 Essence, новости игровых серверов',
        ];
    }

    #[DataProvider('titles')]
    public function testTitle(Locale $locale, string $title, string $expected): void
    {
        $result = (new NewsSeoGenerator())->generate($title, null, 'x', $locale)->title;

        self::assertSame($expected, $result);
        self::assertLessThanOrEqual(65, mb_strlen($result));
    }

    /**
     * @return iterable<string, array{Locale, string, string}>
     */
    public static function titles(): iterable
    {
        yield 'already has the news word' => [Locale::Ru, 'Главные НОВОСТИ недели', 'Главные НОВОСТИ недели'];
        yield 'news word in English' => [Locale::En, 'Weekly News', 'Weekly News'];
        yield 'part of another word is not news' => [Locale::En, 'Newsletter', 'Newsletter — Game Server News'];
        yield 'spaces are collapsed' => [Locale::Ru, " Итоги\u{A0}\n осады ", 'Итоги осады — новости игровых серверов'];
        yield 'exactly 65 with the long ending' => [Locale::Ru, str_repeat('я', 38), str_repeat('я', 38).' — новости игровых серверов'];
        yield 'one more takes the short ending' => [Locale::Ru, str_repeat('я', 39), str_repeat('я', 39).' — новости'];
        yield 'exactly 65 without ending' => [Locale::Ru, str_repeat('я', 65), str_repeat('я', 65)];
        yield 'word without spaces is cut by characters' => [Locale::Ru, str_repeat('я', 66), str_repeat('я', 64).'…'];
        yield 'no step back over half of the limit' => [Locale::Ru, 'Осада '.str_repeat('я', 70), 'Осада '.str_repeat('я', 58).'…'];
        yield 'a complete word stays' => [Locale::Ru, str_repeat('я', 40).' '.str_repeat('ю', 23).', далее', str_repeat('я', 40).' '.str_repeat('ю', 23).'…'];
    }

    #[DataProvider('descriptions')]
    public function testDescription(?string $short, string $content, string $expected): void
    {
        $result = (new NewsSeoGenerator())->generate('Итоги осады!', $short, $content, Locale::Ru)->description;

        self::assertSame($expected, $result);
        self::assertLessThanOrEqual(160, mb_strlen($result));
    }

    /**
     * @return iterable<string, array{string|null, string, string}>
     */
    public static function descriptions(): iterable
    {
        yield 'full stop between short description and text' => ['Кратко', 'Текст', 'Кратко. Текст'];
        yield 'sentence end is kept' => ['Кратко?', 'Текст', 'Кратко? Текст'];
        yield 'text repeats the short description' => ['Кратко', 'Кратко и подробно', 'Кратко и подробно'];
        yield '70 characters are enough' => [str_repeat('я', 70), 'Текст', str_repeat('я', 70)];
        yield '69 characters are extended' => [str_repeat('я', 69), 'Текст', str_repeat('я', 69).'. Текст'];
        yield 'only the short description' => ['Кратко', '<img src="a.png">', 'Кратко'];
        yield 'no texts, title ends a sentence' => [" \u{A0}", '<img src="a.png">', 'Итоги осады! Подробности — в новостях каталога игровых серверов.'];
        yield 'plain text keeps angle brackets' => [null, 'Уровень < 40 и > 20 &amp; клан', 'Уровень < 40 и > 20 &amp; клан'];
        yield 'scripts, styles and comments are removed' => [null, '<style>p{}</style><p>До</p><SCRIPT type="a">alert("<p>x</p>")</SCRIPT><!-- <b>скрыто</b> --><p>после</p>', 'До после'];
        yield 'unclosed script' => [null, '<p>Текст</p><script>alert(1)', 'Текст'];
        yield 'list items and headings' => [null, '<h2><b>Итоги:</b></h2><ul><li>Первый</li><li>Второй!</li><li></li></ul><p>Конец</p>', 'Итоги: Первый. Второй! Конец'];
        yield 'quoted ">" in an attribute' => [null, '<p><img alt="a > b" src="x">Текст</p>', 'Текст'];
        yield 'entities and space before punctuation' => [null, '<p>Клан&nbsp;&laquo;Дракон&raquo; <b>победил</b>, <i>ура</i>!</p>', 'Клан «Дракон» победил, ура!'];
        yield 'encoded tags stay text' => [null, '<p>&lt;script&gt;</p>', '<script>'];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('keywords')]
    public function testKeywords(Locale $locale, string $title, ?string $short, string $content, array $expected): void
    {
        $result = (new NewsSeoGenerator())->generate($title, $short, $content, $locale)->keywords;

        self::assertSame(implode(', ', $expected), $result);
        self::assertLessThanOrEqual(255, mb_strlen($result));
    }

    /**
     * @return iterable<string, array{Locale, string, string|null, string, list<string>}>
     */
    public static function keywords(): iterable
    {
        yield 'event word without a server in the same field' => [Locale::Ru, 'Сервер', 'Открытие', 'x', ['Сервер', 'новости игровых серверов']];
        yield 'repeated phrase' => [Locale::Ru, 'Новости игровых серверов', null, 'x', ['Новости игровых серверов']];
        yield 'separators in the title' => [Locale::Ru, 'Осада,клан; замок', null, 'x', ['Осада клан замок', 'новости игровых серверов']];
        yield 'two different rates, Cyrillic letter' => [
            Locale::Ru, 'Рейты Л2', 'х5, x5 и Х10', 'x100',
            ['Рейты Л2', 'новости Lineage 2', 'новости Л2', 'Lineage 2 x5', 'Lineage 2 x10', 'новости игровых серверов'],
        ];
        yield 'rates and chronicles of another topic' => [Locale::En, 'Chess x5', null, 'In essence, an interlude.', ['Chess x5', 'game server news']];
        yield 'essence in lower case is not a chronicle' => [Locale::En, 'L2 guide', null, 'in essence', ['L2 guide', 'Lineage 2 news', 'L2 news', 'game server news']];
        yield 'fields are not glued together' => [Locale::En, 'Lineage', '2 clans', 'x', ['Lineage', 'game server news']];
        yield 'at most ten phrases' => [
            Locale::En, 'Server opened', 'Server updated', 'Interlude, H5, Essence, x1, x2',
            ['Server opened', 'Lineage 2 news', 'L2 news', 'Lineage 2 Interlude', 'Lineage 2 High Five', 'Lineage 2 Essence', 'Lineage 2 x1', 'Lineage 2 x2', 'server opening', 'server update'],
        ];
        yield 'longest possible list' => [
            Locale::Ru, 'Сервер открыт '.str_repeat('я', 46), 'Обновление серверов', 'Interlude, H5, Essence, x111111, x222222',
            ['Сервер открыт '.str_repeat('я', 46), 'новости Lineage 2', 'новости Л2', 'Lineage 2 Interlude', 'Lineage 2 High Five', 'Lineage 2 Essence', 'Lineage 2 x111111', 'Lineage 2 x222222', 'открытие серверов', 'обновление серверов'],
        ];
    }

    #[DataProvider('longBodies')]
    public function testLongestBodiesAreProcessed(string $body): void
    {
        $seo = (new NewsSeoGenerator())->generate('Итоги', null, mb_substr($body, 0, 100000), Locale::Ru);

        self::assertNotSame('', $seo->description);
        self::assertLessThanOrEqual(160, mb_strlen($seo->description));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function longBodies(): iterable
    {
        yield 'embedded image' => ['<p>Текст</p><img src="data:image/png;base64,'.str_repeat('Ab1=', 24000).'">'];
        yield 'many tags' => [str_repeat('<li>я</li>', 10000)];
        yield 'unclosed tags' => ['<b>'.str_repeat('<a b="', 16000)];
        yield 'unclosed comments' => [str_repeat('<p>я<!-', 14000).'>'];
        yield 'one word' => [str_repeat('я', 100000)];
        yield 'spaces' => ['<b>я</b>'.str_repeat(' ', 99000).'я'];
        yield 'attributes' => ['<p '.str_repeat('a=b ', 24000).'>Текст</p>'];
    }
}
