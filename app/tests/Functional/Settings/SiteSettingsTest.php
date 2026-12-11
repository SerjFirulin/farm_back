<?php

declare(strict_types=1);

namespace App\Tests\Functional\Settings;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;

final class SiteSettingsTest extends CatalogAdminTestCase
{
    public function testOnlyAdministratorManagesSettings(): void
    {
        $this->admin('GET', '/api/v1/admin/settings');
        self::assertResponseStatusCodeSame(403);

        $token = $this->administratorToken();

        $this->request('GET', '/api/v1/admin/settings', token: $token);
        self::assertResponseIsSuccessful();
        $settings = $this->data();
        self::assertSame([], $settings['feedback_emails']);
        self::assertSame('ru', $settings['main_language']);
        self::assertSame(['ru', 'en'], $settings['languages']);

        $this->request('PUT', '/api/v1/admin/settings', [
            'site_name' => ['ru' => 'Топ серверов', 'en' => 'Server Top'],
            'site_url' => 'https://example.com/',
            'feedback_emails' => ['Owner@Example.com'],
            'default_meta_title' => ['ru' => 'Каталог серверов'],
        ], $token);
        self::assertResponseIsSuccessful();
        self::assertSame('https://example.com', $this->data()['site_url']);
        self::assertSame(['owner@example.com'], $this->data()['feedback_emails']);

        $this->request('PUT', '/api/v1/admin/settings', ['site_url' => 'https://example.com/ru', 'feedback_emails' => ['not-an-email']], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['feedback_emails[0]'], $this->violationFields());

        $this->request('PUT', '/api/v1/admin/settings', ['site_url' => 'https://example.com/ru'], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_site_url', $this->errorCode());
    }

    public function testSocialPreviewImageIsAJpegOrPngFromMediaLibrary(): void
    {
        $token = $this->administratorToken();
        $png = $this->createMediaFile('image/png');
        $jpeg = $this->createMediaFile('image/jpeg');
        $webp = $this->createMediaFile('image/webp');
        $pngUrl = $this->mediaUrl($png);
        $jpegImage = ['id' => $jpeg, 'url' => $this->mediaUrl($jpeg)];

        $this->admin('PUT', '/api/v1/admin/settings', ['og_image_id' => $png]);
        self::assertResponseStatusCodeSame(403, 'Only an administrator changes the settings.');

        $this->request('GET', '/api/v1/admin/settings', token: $token);
        self::assertNull($this->data()['og_image']);

        $this->request('PUT', '/api/v1/admin/settings', ['og_image_id' => $png], $token);
        self::assertResponseIsSuccessful();
        self::assertSame(['id' => $png, 'url' => $pngUrl], $this->data()['og_image']);

        $this->request('GET', '/api/v1/admin/settings', token: $token);
        self::assertSame(['id' => $png, 'url' => $pngUrl], $this->data()['og_image']);

        $this->request('PUT', '/api/v1/admin/settings', ['og_image_id' => $jpeg], $token);
        self::assertResponseIsSuccessful();
        self::assertSame($jpegImage, $this->data()['og_image']);

        $this->request('PUT', '/api/v1/admin/settings', ['og_image_id' => $webp], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('unsupported_og_image_type', $this->errorCode());

        $this->request('PUT', '/api/v1/admin/settings', ['og_image_id' => 999999], $token);
        self::assertResponseStatusCodeSame(404);

        foreach ([0, -1, 'abc'] as $invalid) {
            $this->request('PUT', '/api/v1/admin/settings', ['og_image_id' => $invalid], $token);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['og_image_id'], $this->violationFields());
        }

        $this->request('GET', '/api/v1/admin/settings', token: $token);
        self::assertSame($jpegImage, $this->data()['og_image'], 'Rejected changes are not saved.');

        $this->admin('DELETE', '/api/v1/admin/media/'.$jpeg);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('media_in_use', $this->errorCode());

        $this->request('PUT', '/api/v1/admin/settings', ['site_url' => 'https://example.com'], $token);
        self::assertResponseIsSuccessful();
        self::assertNull($this->data()['og_image'], 'PUT replaces all settings.');

        $this->admin('DELETE', '/api/v1/admin/media/'.$jpeg);
        self::assertResponseStatusCodeSame(204);
    }

    public function testNullCharacterInRobotsTxtIsRejectedAndMultilineTextIsStored(): void
    {
        $token = $this->administratorToken();
        $robots = "User-agent: *\r\nDisallow: /admin\nAllow: /";
        $this->request('PUT', '/api/v1/admin/settings', ['robots_txt' => $robots], $token);
        self::assertResponseIsSuccessful();
        self::assertSame($robots, $this->data()['robots_txt']);

        $this->request('PUT', '/api/v1/admin/settings', ['robots_txt' => "User-agent: *\0Disallow: /"], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['robots_txt'], $this->violationFields());

        $this->request('GET', '/api/v1/admin/settings', token: $token);
        self::assertSame($robots, $this->data()['robots_txt'], 'Rejected change is not saved.');
    }

    public function testCacheCanBeClearedForGameOrWholeSite(): void
    {
        $token = $this->administratorToken();
        $gameId = $this->createGame();
        $this->request('GET', '/api/v1/games/lineage-2');
        self::assertSame('Lineage 2', $this->data()['name']);

        $this->connection()->executeStatement('UPDATE games SET name = ?', ['{"ru": "Изменено напрямую", "en": "Changed directly"}']);
        $this->request('GET', '/api/v1/games/lineage-2');
        self::assertSame('Lineage 2', $this->data()['name'], 'Served from cache.');

        $this->request('POST', '/api/v1/admin/cache/clear', ['game_id' => $gameId], $token);
        self::assertResponseStatusCodeSame(204);

        $this->request('POST', '/api/v1/admin/cache/clear', token: $token);
        self::assertResponseStatusCodeSame(204);
        $this->request('GET', '/api/v1/games/lineage-2');
        self::assertSame('Changed directly', $this->data()['name']);
    }
}
