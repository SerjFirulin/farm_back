<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeOption;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\ServerGroup;
use App\Cms\Domain\Model\ContentBlock;
use App\Cms\Domain\Model\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `$` без модификатора D совпадает и перед завершающим переводом строки.
 */
final class FormatPatternsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function patterns(): iterable
    {
        yield 'Game.SLUG' => [Game::SLUG_PATTERN, 'lineage-2'];
        yield 'Page.SLUG' => [Page::SLUG_PATTERN, 'about-us'];
        yield 'ContentBlock.CODE' => [ContentBlock::CODE_PATTERN, 'footer_text'];
        yield 'ServerGroup.CODE' => [ServerGroup::CODE_PATTERN, 'popular'];
        yield 'AttributeField.KEY' => [AttributeField::KEY_PATTERN, 'rates'];
        yield 'AttributeOption.VALUE' => [AttributeOption::VALUE_PATTERN, 'x100'];
    }

    #[DataProvider('patterns')]
    public function testValidValuePasses(string $pattern, string $valid): void
    {
        self::assertSame(1, preg_match($pattern, $valid));
    }

    #[DataProvider('patterns')]
    public function testTrailingNewlineIsRejected(string $pattern, string $valid): void
    {
        self::assertSame(0, preg_match($pattern, $valid."\n"));
        self::assertSame(0, preg_match($pattern, $valid."\r\n"));
    }
}
