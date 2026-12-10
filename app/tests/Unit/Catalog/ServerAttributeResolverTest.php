<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog;

use App\Catalog\Domain\Attribute\ServerAttributeResolver;
use App\Catalog\Domain\Attribute\ServerAttributes;
use PHPUnit\Framework\TestCase;

final class ServerAttributeResolverTest extends TestCase
{
    use CatalogFixtures;

    public function testTakesLabelsAndOrderFromTemplateAndAddsCustomAttributes(): void
    {
        $items = (new ServerAttributeResolver())->resolve($this->template(), new ServerAttributes(
            ['chronicles' => 'high-five', 'rates' => 5],
            [['key' => 'note', 'type' => 'text', 'label' => ['ru' => 'Заметка'], 'value' => ['ru' => 'Без доната'], 'position' => 0]],
        ));

        self::assertSame(['note', 'rates', 'chronicles'], array_column($items, 'key'));
        self::assertSame(['ru' => 'Хроники'], $items[2]['label']);
        self::assertSame(['ru' => 'High Five'], $items[2]['value_label'] ?? null);
        self::assertTrue($items[0]['custom']);
        self::assertFalse($items[1]['custom']);
    }

    public function testTemplateChangesApplyWithoutResavingServer(): void
    {
        $template = $this->template();
        $attributes = new ServerAttributes(['chronicles' => 'high-five', 'rates' => 5], []);

        $template->update('L2', null, $this->fields('Версия игры', withHighFive: false), new \DateTimeImmutable());
        $items = (new ServerAttributeResolver())->resolve($template, $attributes);

        self::assertSame(['rates'], array_column($items, 'key'), 'A value whose option was removed is not shown.');

        $template->update('L2', null, $this->fields('Версия игры'), new \DateTimeImmutable());
        $items = (new ServerAttributeResolver())->resolve($template, $attributes);

        self::assertSame(['ru' => 'Версия игры'], $items[1]['label']);
    }
}
