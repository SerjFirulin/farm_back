<?php

declare(strict_types=1);

namespace App\Tests\Unit\Seo;

use App\Seo\Application\Public\PageSeoGenerator;
use App\Seo\Domain\Model\SeoFields;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\Locale;
use PHPUnit\Framework\TestCase;

final class PageSeoGeneratorTest extends TestCase
{
    private PageSeoGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new PageSeoGenerator();
    }

    public function testTitleAppendsSiteNameWhenItFits(): void
    {
        self::assertSame('About us — Game Servers', $this->generator->title('About us', 'Game Servers'));
    }

    public function testTitleWithoutSiteNameIsTheName(): void
    {
        self::assertSame('About us', $this->generator->title('About us', null));
    }

    public function testTitleCollapsesWhitespaceOfTheName(): void
    {
        self::assertSame('About us — Site', $this->generator->title("  About \n us ", 'Site'));
    }

    public function testTitleDropsSiteNameWhenResultIsTooLong(): void
    {
        $name = str_repeat('word ', 12).'end';

        $title = $this->generator->title($name, 'Game Servers Catalog');

        self::assertStringNotContainsString('Game Servers', $title);
        self::assertLessThanOrEqual(65, mb_strlen($title));
    }

    public function testTitleKeepsSiteNameAtExactLimit(): void
    {
        $site = str_repeat('s', 20);
        $name = str_repeat('n', 65 - 3 - 20);

        self::assertSame($name.' — '.$site, $this->generator->title($name, $site));
        self::assertSame($name, $this->generator->title($name, $site.'x'));
    }

    public function testTitleCutsVeryLongNameToTheLimit(): void
    {
        $title = $this->generator->title(str_repeat('abc ', 40), 'Site');

        self::assertLessThanOrEqual(65, mb_strlen($title));
        self::assertStringEndsWith('…', $title);
    }

    public function testEmptyContentGetsGenericSentenceInPageLanguage(): void
    {
        self::assertSame('About us. Информация на сайте каталога игровых серверов.', $this->generator->description('About us', '', Locale::Ru));
        self::assertSame('About us. Information on the game server catalog website.', $this->generator->description('About us', '<p> </p>', Locale::En));
    }

    public function testShortContentFollowsPageName(): void
    {
        self::assertSame('About us. Short text here.', $this->generator->description('About us', '<p>Short text here.</p>', Locale::En));
        self::assertSame('Rules! Read them.', $this->generator->description('Rules!', 'Read them.', Locale::En));
    }

    public function testSufficientContentIsUsedAlone(): void
    {
        $content = 'This text is long enough to describe the page by itself without a name before it.';

        self::assertGreaterThanOrEqual(70, mb_strlen($content));
        self::assertSame($content, $this->generator->description('About us', $content, Locale::En));
    }

    public function testDescriptionIsCutToLimitAtWordBoundary(): void
    {
        $description = $this->generator->description('About us', str_repeat('lorem ipsum ', 50), Locale::En);

        self::assertLessThanOrEqual(160, mb_strlen($description));
        self::assertStringEndsWith('…', $description);
        self::assertStringNotContainsString('<', $description);
    }

    public function testManualRobotsValuesAreRestricted(): void
    {
        foreach (SeoFields::ROBOTS as $robots) {
            self::assertSame($robots, $this->fields($robots)->robots);
        }

        self::assertNull($this->fields(null)->robots);

        foreach (['index', 'INDEX,FOLLOW', 'index, follow', 'none', '', 'index,follow,noarchive'] as $invalid) {
            try {
                $this->fields($invalid);
                self::fail('Expected a violation for "'.$invalid.'".');
            } catch (DomainRuleViolation $violation) {
                self::assertSame('invalid_robots', $violation->errorCode);
            }
        }
    }

    private function fields(?string $robots): SeoFields
    {
        return new SeoFields(null, null, null, null, null, null, null, null, $robots);
    }
}
