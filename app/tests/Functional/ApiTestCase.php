<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class ApiTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        static::getContainer()->get('cache.rate_limiter')->clear();
        static::getContainer()->get('app.tagged_cache')->clear();

        $this->connection()->executeStatement(
            'TRUNCATE users, user_access_tokens, user_password_reset_tokens, admin_users, admin_access_tokens, admin_sign_in_failures,
                games, attribute_templates, servers, server_groups, placements, server_likes,
                news, news_likes, media_files, site_settings, cms_pages, cms_content_blocks, seo_entries,
                feedback_messages, feedback_comments, admin_action_log, messenger_messages,
                content_collection_runs, content_collection_run_sections, content_collection_switches,
                content_collection_ai_calls, content_collection_processed_records, content_collection_league_card_writes RESTART IDENTITY CASCADE',
        );
    }

    /**
     * @param array<mixed>          $body
     * @param array<string, string> $headers
     */
    protected function request(string $method, string $uri, array $body = [], ?string $token = null, array $headers = []): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        $this->client->request($method, $uri, server: $server, content: [] === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<mixed>
     */
    protected function json(): array
    {
        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    protected function errorCode(): mixed
    {
        $json = $this->json();
        self::assertIsArray($json['error'] ?? null);

        return $json['error']['code'] ?? null;
    }

    protected function connection(): Connection
    {
        return static::getContainer()->get('doctrine.dbal.default_connection');
    }
}
