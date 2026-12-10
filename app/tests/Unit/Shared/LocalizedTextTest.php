<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Domain\Locale;
use App\Shared\Domain\LocalizedText;
use PHPUnit\Framework\TestCase;

final class LocalizedTextTest extends TestCase
{
    public function testKeepsLocaleOrderTrimsAndSkipsNull(): void
    {
        $text = new LocalizedText(['en' => ' Rates ', 'ru' => 'Рейты']);

        self::assertSame(['ru' => 'Рейты', 'en' => 'Rates'], $text->toArray());
        self::assertSame(['ru' => 'Рейты'], (new LocalizedText(['ru' => 'Рейты', 'en' => null]))->toArray());
        self::assertNull((new LocalizedText(['ru' => 'Рейты']))->in(Locale::En));
    }

    public function testRejectsUnknownLocaleEmptyTextAndEmptySet(): void
    {
        foreach ([['de' => 'Raten'], ['ru' => '  '], [], ['ru' => 5]] as $values) {
            try {
                new LocalizedText($values);
                self::fail('Expected InvalidArgumentException for '.json_encode($values));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
