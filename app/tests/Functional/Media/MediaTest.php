<?php

declare(strict_types=1);

namespace App\Tests\Functional\Media;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MediaTest extends CatalogAdminTestCase
{
    /** 1x1 transparent PNG. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private string $storageDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storageDirectory = (string) static::getContainer()->getParameter('app.media_directory');
        (new Filesystem())->remove($this->storageDirectory);
    }

    public function testUploadStoresImageUnderGeneratedName(): void
    {
        $this->upload((string) base64_decode(self::PNG, true), 'My Logo.png');

        self::assertResponseStatusCodeSame(201);
        $media = $this->data();
        self::assertSame('image/png', $media['mime_type']);
        self::assertSame([1, 1], [$media['width'], $media['height']]);
        $url = $this->stringAt($media, 'url');
        self::assertMatchesRegularExpression('#^http://localhost:8080/uploads/\d{4}/\d{2}/[0-9a-f]{32}\.png$#', $url);
        self::assertFileExists($this->storageDirectory.'/'.substr($url, \strlen('http://localhost:8080/uploads/')));
    }

    public function testRejectsFilesThatAreNotImages(): void
    {
        $this->upload('<?php echo "hacked";', 'logo.png');
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['file'], $this->violationFields());

        $this->client->request('POST', '/api/v1/admin/media', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->adminToken]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testRequiresAdminToken(): void
    {
        $this->client->request('POST', '/api/v1/admin/media', files: ['file' => $this->file((string) base64_decode(self::PNG, true), 'logo.png')]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testImagesAreShownInAdminAndPublicViews(): void
    {
        $logo = $this->uploadedId();
        $serverLogo = $this->uploadedId();
        $newsImage = $this->uploadedId();

        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'lineage-2', 'name' => ['ru' => 'Lineage 2'], 'logo_id' => $logo]);
        self::assertResponseStatusCodeSame(201);
        $gameId = $this->intAt($this->data(), 'id');
        $logoView = $this->data()['logo'];
        self::assertIsArray($logoView);
        self::assertSame($logo, $logoView['id']);

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => 'Scryde', 'url' => 'https://example.com', 'logo_id' => $serverLogo]);
        $serverId = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($serverId, $this->createGroup($gameId)));
        $this->admin('POST', '/api/v1/admin/news', ['title' => ['ru' => 'Новость'], 'content' => ['ru' => 'Текст'], 'status' => 'published', 'image_id' => $newsImage]);
        self::assertResponseStatusCodeSame(201);

        $this->request('GET', '/api/v1/games');
        self::assertStringStartsWith('http://localhost:8080/uploads/', $this->firstString('logo_url'));

        $this->request('GET', '/api/v1/games/lineage-2/servers');
        self::assertStringStartsWith('http://localhost:8080/uploads/', $this->firstString('logo_url'));

        $this->request('GET', '/api/v1/news');
        self::assertStringStartsWith('http://localhost:8080/uploads/', $this->firstString('image_url'));

        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'cs2', 'name' => ['ru' => 'CS2'], 'logo_id' => 999]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testImageInUseCannotBeDeleted(): void
    {
        $logo = $this->uploadedId();
        $this->admin('GET', '/api/v1/admin/media/'.$logo);
        $url = $this->stringAt($this->data(), 'url');
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'lineage-2', 'name' => ['ru' => 'Lineage 2'], 'logo_id' => $logo]);
        $gameId = $this->intAt($this->data(), 'id');

        $this->admin('DELETE', '/api/v1/admin/media/'.$logo);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('media_in_use', $this->errorCode());

        $this->admin('PUT', '/api/v1/admin/games/'.$gameId, ['slug' => 'lineage-2', 'name' => ['ru' => 'Lineage 2'], 'logo_id' => null]);
        self::assertNull($this->data()['logo']);

        $this->admin('DELETE', '/api/v1/admin/media/'.$logo);
        self::assertResponseStatusCodeSame(204);
        self::assertFileDoesNotExist($this->storageDirectory.'/'.substr($url, \strlen('http://localhost:8080/uploads/')));
    }

    private function firstString(string $key): string
    {
        return $this->stringAt($this->first(), $key);
    }

    private function uploadedId(): int
    {
        $this->upload((string) base64_decode(self::PNG, true), 'logo.png');
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    private function upload(string $content, string $name): void
    {
        $this->client->request(
            'POST',
            '/api/v1/admin/media',
            files: ['file' => $this->file($content, $name)],
            server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->adminToken, 'HTTP_ACCEPT' => 'application/json'],
        );
    }

    private function file(string $content, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        self::assertIsString($path);
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }
}
