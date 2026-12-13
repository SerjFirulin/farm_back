<?php

declare(strict_types=1);

namespace App\Tests\Unit\Seo;

use App\Seo\Application\Public\ChronicleSeoTexts;
use App\Seo\Application\Public\OpenGraphLocale;
use App\Seo\Application\Public\SiteUrls;
use App\Seo\Domain\Model\SeoPageType;
use App\Shared\Domain\Locale;
use PHPUnit\Framework\TestCase;

final class SiteUrlsTest extends TestCase
{
    public function testPagePathsOfFixedPages(): void
    {
        self::assertSame('', SiteUrls::pagePath(SeoPageType::Home, null));
        self::assertSame('/news', SiteUrls::pagePath(SeoPageType::News, null));
        self::assertSame('/news', SiteUrls::pagePath(SeoPageType::News, null, 1));
        self::assertSame('/news?page=3', SiteUrls::pagePath(SeoPageType::News, null, 3));
        self::assertSame('/games/lineage-2', SiteUrls::pagePath(SeoPageType::Game, 'lineage-2'));
    }

    public function testGamePageNeedsSlug(): void
    {
        $this->expectException(\LogicException::class);

        SiteUrls::pagePath(SeoPageType::Game, null);
    }

    public function testChroniclePageHasItsOwnBuilder(): void
    {
        $this->expectException(\LogicException::class);

        SiteUrls::pagePath(SeoPageType::Chronicle, 'lineage-2');
    }

    public function testChronicleStaticAndNewsPaths(): void
    {
        self::assertSame('/games/lineage-2/high-five', SiteUrls::chroniclePath('lineage-2', 'high-five'));
        self::assertSame('/games/lineage-2/high-five?page=2', SiteUrls::chroniclePath('lineage-2', 'high-five', 2));
        self::assertSame('/pages/about', SiteUrls::staticPagePath('about'));
        self::assertSame('/news/42', SiteUrls::newsItemPath(42));
    }

    public function testUrlPutsLanguageBeforePath(): void
    {
        self::assertSame('https://example.com/ru', SiteUrls::url('https://example.com', Locale::Ru, ''));
        self::assertSame('https://example.com/en/news/7', SiteUrls::url('https://example.com', Locale::En, '/news/7'));
    }

    public function testOpenGraphLocales(): void
    {
        self::assertSame('ru_RU', OpenGraphLocale::of(Locale::Ru));
        self::assertSame('en_US', OpenGraphLocale::of(Locale::En));
    }

    public function testAlternateOpenGraphLocalesSkipCurrentAndXDefault(): void
    {
        $alternates = [
            ['hreflang' => 'ru', 'url' => 'https://example.com/ru'],
            ['hreflang' => 'en', 'url' => 'https://example.com/en'],
            ['hreflang' => 'x-default', 'url' => 'https://example.com/ru'],
        ];

        self::assertSame(['en_US'], OpenGraphLocale::alternates($alternates, Locale::Ru));
        self::assertSame(['ru_RU'], OpenGraphLocale::alternates($alternates, Locale::En));
        self::assertSame([], OpenGraphLocale::alternates([$alternates[0]], Locale::Ru));
        self::assertSame([], OpenGraphLocale::alternates([], Locale::Ru));
    }

    public function testChronicleTextsFollowLanguage(): void
    {
        self::assertSame('Топ серверов Lineage 2 High Five', ChronicleSeoTexts::title('Lineage 2', 'High Five', Locale::Ru));
        self::assertSame('Top Lineage 2 High Five Servers', ChronicleSeoTexts::title('Lineage 2', 'High Five', Locale::En));
        self::assertStringContainsString('Lineage 2 High Five', ChronicleSeoTexts::description('Lineage 2', 'High Five', Locale::Ru));
        self::assertStringContainsString('sorted by likes', ChronicleSeoTexts::description('Lineage 2', 'High Five', Locale::En));
        self::assertSame(' — страница 2', ChronicleSeoTexts::listPageSuffix(2, Locale::Ru));
        self::assertSame(' — page 2', ChronicleSeoTexts::listPageSuffix(2, Locale::En));
    }
}
