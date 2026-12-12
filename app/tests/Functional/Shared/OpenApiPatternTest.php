<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared;

use App\Catalog\Domain\Model\AttributeOption;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * docs/openapi.json is generated from the code. A format pattern with the D modifier is not converted to an
 * OpenAPI "pattern" by itself, so the description keeps it only through an explicit HTML pattern.
 */
final class OpenApiPatternTest extends KernelTestCase
{
    public function testChronicleOfSeoEntryHasPattern(): void
    {
        $generator = static::getContainer()->get('nelmio_api_doc.generator.default');

        $spec = json_decode($generator->generate()->toJson(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($spec);
        self::assertIsArray($spec['components'] ?? null);
        self::assertIsArray($spec['components']['schemas'] ?? null);
        self::assertIsArray($spec['components']['schemas']['SeoEntryRequest'] ?? null);
        $schema = $spec['components']['schemas']['SeoEntryRequest'];
        self::assertIsArray($schema['properties'] ?? null);
        self::assertIsArray($schema['properties']['chronicle'] ?? null);

        self::assertSame(AttributeOption::VALUE_FORMAT, $schema['properties']['chronicle']['pattern'] ?? null);
    }
}
