<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Data only. Safe to run when the game is missing (nothing changes) or its SEO entry already exists (the four fields
 * are overwritten, the other fields stay). Down restores the values recorded before the change (name "Пое" / "Poe",
 * no manual title, description, keywords and H1) and leaves alone values edited in the admin panel after the migration.
 * The migration does not clear the cache: run "cache:pool:clear app.tagged_cache" after it.
 */
final class Version20261213210000 extends AbstractMigration
{
    private const string SLUG = 'poe2';

    private const array OLD_NAME = ['ru' => 'Пое', 'en' => 'Poe'];

    private const array NEW_NAME = ['ru' => 'Path of Exile 2', 'en' => 'Path of Exile 2'];

    private const array META_TITLE = [
        'ru' => 'Path of Exile 2: новости и обновления игры',
        'en' => 'Path of Exile 2: Game News and Updates',
    ];

    private const array META_DESCRIPTION = [
        'ru' => 'Новости Path of Exile 2 в каталоге игровых серверов: анонсы, патчи и обновления игры. Читайте краткие анонсы и открывайте полный текст.',
        'en' => 'Path of Exile 2 news in the game server catalog: announcements, patches and game updates. Skim the short summaries and open the full story.',
    ];

    private const array META_KEYWORDS = [
        'ru' => 'path of exile 2, poe 2, пое 2, новости path of exile 2, новости poe 2, патчи path of exile 2',
        'en' => 'path of exile 2, poe 2, path of exile 2 news, poe 2 news, path of exile 2 patch notes',
    ];

    private const array H1 = [
        'ru' => 'Path of Exile 2: новости игры',
        'en' => 'Path of Exile 2 News',
    ];

    private const string PAGE_KEY = "(SELECT 'game:' || id FROM games WHERE slug = :slug)";

    private const string SEO_FIELDS_MATCH = 'meta_title = CAST(:title AS jsonb) AND meta_description = CAST(:description AS jsonb)
        AND meta_keywords = CAST(:keywords AS jsonb) AND h1 = CAST(:h1 AS jsonb)';

    public function getDescription(): string
    {
        return 'Game poe2: name "Path of Exile 2" and the manual SEO of its page (T-071).';
    }

    public function up(Schema $schema): void
    {
        $replaced = $this->connection->fetchOne(
            'SELECT count(*) FROM seo_entries WHERE page_key = '.self::PAGE_KEY.'
                AND (meta_title IS NOT NULL OR meta_description IS NOT NULL OR meta_keywords IS NOT NULL OR h1 IS NOT NULL)
                AND (meta_title, meta_description, meta_keywords, h1) IS DISTINCT FROM
                    (CAST(:title AS jsonb), CAST(:description AS jsonb), CAST(:keywords AS jsonb), CAST(:h1 AS jsonb))',
            $this->seoParameters(),
        );
        $this->warnIf(0 !== (int) $replaced, 'The SEO entry of the poe2 page has other manual values; they are replaced and down will not bring them back.');

        $this->addSql(
            'UPDATE games SET name = CAST(:new AS jsonb), updated_at = :now WHERE slug = :slug AND name <> CAST(:new AS jsonb)',
            ['new' => $this->json(self::NEW_NAME), 'now' => $this->now(), 'slug' => self::SLUG],
        );

        $this->addSql(
            "INSERT INTO seo_entries (page_key, page_type, game_id, meta_title, meta_description, meta_keywords, h1, updated_at)
                SELECT 'game:' || id, 'game', id, CAST(:title AS jsonb), CAST(:description AS jsonb), CAST(:keywords AS jsonb), CAST(:h1 AS jsonb), :now
                FROM games WHERE slug = :slug
                ON CONFLICT (page_key) DO UPDATE SET
                    meta_title = EXCLUDED.meta_title,
                    meta_description = EXCLUDED.meta_description,
                    meta_keywords = EXCLUDED.meta_keywords,
                    h1 = EXCLUDED.h1,
                    updated_at = EXCLUDED.updated_at
                WHERE (seo_entries.meta_title, seo_entries.meta_description, seo_entries.meta_keywords, seo_entries.h1)
                    IS DISTINCT FROM (EXCLUDED.meta_title, EXCLUDED.meta_description, EXCLUDED.meta_keywords, EXCLUDED.h1)",
            [...$this->seoParameters(), 'now' => $this->now()],
        );
    }

    public function down(Schema $schema): void
    {
        // An entry that holds nothing but these texts did not exist before the migration.
        $this->addSql(
            'DELETE FROM seo_entries WHERE page_key = '.self::PAGE_KEY.' AND '.self::SEO_FIELDS_MATCH.'
                AND og_title IS NULL AND og_description IS NULL AND og_image_id IS NULL AND canonical_url IS NULL
                AND robots IS NULL AND text_title IS NULL AND text IS NULL',
            $this->seoParameters(),
        );

        $this->addSql(
            'UPDATE seo_entries SET meta_title = NULL, meta_description = NULL, meta_keywords = NULL, h1 = NULL, updated_at = :now
                WHERE page_key = '.self::PAGE_KEY.' AND '.self::SEO_FIELDS_MATCH,
            [...$this->seoParameters(), 'now' => $this->now()],
        );

        $this->addSql(
            'UPDATE games SET name = CAST(:old AS jsonb), updated_at = :now WHERE slug = :slug AND name = CAST(:new AS jsonb)',
            ['old' => $this->json(self::OLD_NAME), 'new' => $this->json(self::NEW_NAME), 'now' => $this->now(), 'slug' => self::SLUG],
        );
    }

    /**
     * @return array{slug: string, title: string, description: string, keywords: string, h1: string}
     */
    private function seoParameters(): array
    {
        return [
            'slug' => self::SLUG,
            'title' => $this->json(self::META_TITLE),
            'description' => $this->json(self::META_DESCRIPTION),
            'keywords' => $this->json(self::META_KEYWORDS),
            'h1' => $this->json(self::H1),
        ];
    }

    /**
     * @param array<string, string> $text
     */
    private function json(array $text): string
    {
        return json_encode($text, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }

    private function now(): string
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
