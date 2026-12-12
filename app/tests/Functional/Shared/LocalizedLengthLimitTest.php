<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Short localized fields (names, titles, labels, SEO titles) are limited to 255 characters per language,
 * SEO descriptions and keywords to 500; long texts are not limited this way.
 */
final class LocalizedLengthLimitTest extends CatalogAdminTestCase
{
    /**
     * @return iterable<string, array{string, string, string, string, int}> method, uri, body key (dotted), locale, limit
     */
    public static function limitedFields(): iterable
    {
        $cases = [
            'game name' => ['POST', '/api/v1/admin/games', 'name', 255],
            'server group title' => ['POST', '/api/v1/admin/server-groups', 'title', 255],
            'page title' => ['POST', '/api/v1/admin/pages', 'title', 255],
            'content block title' => ['POST', '/api/v1/admin/content-blocks', 'title', 255],
            'attribute label' => ['POST', '/api/v1/admin/attribute-templates', 'fields.0.label', 255],
            'option label' => ['POST', '/api/v1/admin/attribute-templates', 'fields.0.options.0.label', 255],
            'seo meta_title' => ['PUT', '/api/v1/admin/seo', 'meta_title', 255],
            'seo h1' => ['PUT', '/api/v1/admin/seo', 'h1', 255],
            'seo og_title' => ['PUT', '/api/v1/admin/seo', 'og_title', 255],
            'seo meta_description' => ['PUT', '/api/v1/admin/seo', 'meta_description', 500],
            'seo og_description' => ['PUT', '/api/v1/admin/seo', 'og_description', 500],
            'seo meta_keywords' => ['PUT', '/api/v1/admin/seo', 'meta_keywords', 500],
            'settings site_name' => ['PUT', '/api/v1/admin/settings', 'site_name', 255],
            'settings default_meta_title' => ['PUT', '/api/v1/admin/settings', 'default_meta_title', 255],
            'settings default_meta_description' => ['PUT', '/api/v1/admin/settings', 'default_meta_description', 500],
        ];

        foreach ($cases as $name => [$method, $uri, $key, $limit]) {
            foreach (['ru', 'en'] as $locale) {
                yield $name.' '.$locale => [$method, $uri, $key, $locale, $limit];
            }
        }
    }

    #[DataProvider('limitedFields')]
    public function testLimit(string $method, string $uri, string $key, string $locale, int $limit): void
    {
        $token = $this->administratorToken();
        $gameId = $this->createGame('base');

        // Cyrillic: the limit counts characters, not bytes.
        $tooLong = str_repeat('ж', $limit + 1);
        $atLimit = str_repeat('ж', $limit);

        $this->request($method, $uri, $this->body($uri, $key, $locale, $tooLong, $gameId), $token);
        self::assertResponseStatusCodeSame(422, $key.' '.$locale);
        self::assertSame([$this->violationPath($key).'.'.$locale], $this->violationFields());

        $this->request($method, $uri, $this->body($uri, $key, $locale, $atLimit, $gameId), $token);
        self::assertResponseIsSuccessful($key.' '.$locale);
    }

    public function testLongTextsAreNotLimitedLikeTitles(): void
    {
        $token = $this->administratorToken();
        $gameId = $this->createGame('base');
        $long = str_repeat('Длинный текст. ', 60);

        $this->request('POST', '/api/v1/admin/news', ['title' => ['ru' => 'Новость'], 'short_description' => ['ru' => $long], 'content' => ['ru' => $long], 'status' => 'draft'], $token);
        self::assertResponseStatusCodeSame(201);

        $this->request('POST', '/api/v1/admin/pages', ['slug' => 'rules', 'title' => ['ru' => 'Правила'], 'content' => ['ru' => $long], 'status' => 'draft'], $token);
        self::assertResponseStatusCodeSame(201);

        $this->request('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => 'Scryde', 'url' => 'https://example.com', 'description' => ['ru' => $long]], $token);
        self::assertResponseStatusCodeSame(201);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(string $uri, string $key, string $locale, string $value, int $gameId): array
    {
        $text = 'en' === $locale ? ['ru' => 'Основа', 'en' => $value] : ['ru' => $value];

        $base = match (true) {
            str_ends_with($uri, '/games') => ['slug' => 'limit-game'],
            str_ends_with($uri, '/server-groups') => ['game_id' => $gameId, 'code' => 'upcoming'],
            str_ends_with($uri, '/pages') => ['slug' => 'limit-page', 'content' => ['ru' => 'x'], 'status' => 'draft'],
            str_ends_with($uri, '/content-blocks') => ['code' => 'limit_block', 'content' => ['ru' => 'x']],
            str_ends_with($uri, '/attribute-templates') => ['game_id' => $gameId, 'name' => 'Шаблон'],
            str_ends_with($uri, '/seo') => ['page' => 'game', 'game_id' => $gameId],
            default => [],
        };

        if (str_ends_with($uri, '/attribute-templates')) {
            $field = ['key' => 'mode', 'type' => 'select', 'label' => ['ru' => 'Режим'], 'options' => [['value' => 'pvp', 'label' => ['ru' => 'PvP']]]];
            $parts = explode('.', $key);
            \count($parts) > 3 ? $field['options'][0]['label'] = $text : $field['label'] = $text;
            $base['fields'] = [$field];

            return $base;
        }

        $base[$key] = $text;

        return $base;
    }

    private function violationPath(string $key): string
    {
        // fields.0.options.0.label => fields[0].options[0].label
        return (string) preg_replace('/\.(\d+)/', '[$1]', $key);
    }
}
