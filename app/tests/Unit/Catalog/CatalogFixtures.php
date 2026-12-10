<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog;

use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeOption;
use App\Catalog\Domain\Model\AttributeTemplate;
use App\Catalog\Domain\Model\AttributeType;
use App\Catalog\Domain\Model\Game;
use App\Shared\Domain\LocalizedText;

trait CatalogFixtures
{
    /**
     * Fields: rates (number, required, pos 1), chronicles (select, pos 2), pvp (boolean, pos 3), opened (date, pos 4).
     */
    private function template(): AttributeTemplate
    {
        $now = new \DateTimeImmutable();
        $game = new Game('lineage-2', $this->text('Lineage 2'), 0, true, $now);

        return new AttributeTemplate($game, 'L2', null, $this->fields(), $now);
    }

    /**
     * @return list<AttributeField>
     */
    private function fields(string $chroniclesLabel = 'Хроники', bool $withHighFive = true): array
    {
        $options = [new AttributeOption('interlude', $this->text('Interlude'))];

        if ($withHighFive) {
            $options[] = new AttributeOption('high-five', $this->text('High Five'));
        }

        return [
            new AttributeField('opened', AttributeType::Date, $this->text('Открытие'), false, false, 4, []),
            new AttributeField('rates', AttributeType::Number, $this->text('Рейты'), true, false, 1, []),
            new AttributeField('pvp', AttributeType::Boolean, $this->text('PvP'), false, true, 3, []),
            new AttributeField('chronicles', AttributeType::Select, $this->text($chroniclesLabel), false, true, 2, $options),
        ];
    }

    private function text(string $ru): LocalizedText
    {
        return new LocalizedText(['ru' => $ru]);
    }
}
