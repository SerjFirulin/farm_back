<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Every admin route is checked for each kind of caller: guest, site user, editor, administrator.
 * The route list comes from the router, so a new admin endpoint fails this test until it is classified.
 */
final class AdminAccessMatrixTest extends CatalogAdminTestCase
{
    /** Routes of the admin API that are open to everyone: sign-in and the session cookie. */
    private const array PUBLIC_PATHS = ['/api/v1/admin/auth/login', '/api/v1/admin/auth/session'];

    /** Routes that sign the caller out; they would end the token used by the rest of the checks. */
    private const array SIGN_OUT_PATHS = ['/api/v1/admin/auth/logout'];

    /** Prefixes of sections closed to editors. */
    private const array ADMINISTRATOR_ONLY = [
        '/api/v1/admin/users',
        '/api/v1/admin/admins',
        '/api/v1/admin/settings',
        '/api/v1/admin/cache/clear',
        '/api/v1/admin/action-log',
        '/api/v1/admin/content-collection',
    ];

    /** Prefixes of sections open to editors. */
    private const array EDITOR_SECTIONS = [
        '/api/v1/admin/auth/me',
        '/api/v1/admin/dashboard',
        '/api/v1/admin/games',
        '/api/v1/admin/server-groups',
        '/api/v1/admin/attribute-templates',
        '/api/v1/admin/servers',
        '/api/v1/admin/placements',
        '/api/v1/admin/news',
        '/api/v1/admin/pages',
        '/api/v1/admin/content-blocks',
        '/api/v1/admin/seo',
        '/api/v1/admin/media',
        '/api/v1/admin/feedback',
    ];

    public function testEveryAdminRouteBelongsToAKnownSection(): void
    {
        $unclassified = [];

        foreach ($this->adminRoutes() as [, $path]) {
            if (!$this->startsWithAny($path, [...self::PUBLIC_PATHS, ...self::SIGN_OUT_PATHS, ...self::ADMINISTRATOR_ONLY, ...self::EDITOR_SECTIONS])) {
                $unclassified[] = $path;
            }
        }

        self::assertSame([], array_values(array_unique($unclassified)), 'Classify new admin routes in AdminAccessMatrixTest.');
        self::assertGreaterThan(50, \count($this->adminRoutes()), 'The router has to expose the admin API.');
    }

    public function testGuestIsRejectedEverywhere(): void
    {
        foreach ($this->protectedRoutes() as [$method, $path]) {
            $this->request($method, $path);

            self::assertResponseStatusCodeSame(401, $method.' '.$path);
            self::assertSame('unauthorized', $this->errorCode(), $method.' '.$path);
        }
    }

    public function testSiteUserTokenIsRejectedEverywhere(): void
    {
        $token = $this->userToken('player@example.com');

        foreach ($this->protectedRoutes() as [$method, $path]) {
            $this->request($method, $path, token: $token);

            self::assertResponseStatusCodeSame(401, $method.' '.$path);
        }
    }

    public function testGarbageTokenIsRejectedEverywhere(): void
    {
        foreach ($this->protectedRoutes() as [$method, $path]) {
            $this->request($method, $path, token: 'not-a-real-token');

            self::assertResponseStatusCodeSame(401, $method.' '.$path);
        }
    }

    public function testEditorIsForbiddenInAdministratorSectionsOnly(): void
    {
        foreach ($this->protectedRoutes() as [$method, $path]) {
            $this->admin($method, $path);
            $status = $this->client->getResponse()->getStatusCode();

            if ($this->startsWithAny($path, self::ADMINISTRATOR_ONLY)) {
                self::assertSame(403, $status, 'Editor must not reach '.$method.' '.$path);
                self::assertSame('forbidden', $this->errorCode(), $method.' '.$path);
            } else {
                self::assertNotContains($status, [401, 403], 'Editor must reach '.$method.' '.$path);
            }
        }
    }

    public function testAdministratorReachesEverySection(): void
    {
        $token = $this->administratorToken();

        foreach ($this->protectedRoutes() as [$method, $path]) {
            $this->request($method, $path, token: $token);

            self::assertNotContains($this->client->getResponse()->getStatusCode(), [401, 403], 'Administrator must reach '.$method.' '.$path);
        }
    }

    public function testEditorCannotChangeSettingsOrClearCacheEvenWithValidBody(): void
    {
        $this->admin('PUT', '/api/v1/admin/settings', ['site_name' => ['ru' => 'Hacked']]);
        self::assertResponseStatusCodeSame(403);

        $this->admin('POST', '/api/v1/admin/cache/clear', ['scope' => 'all']);
        self::assertResponseStatusCodeSame(403);

        $this->admin('POST', '/api/v1/admin/admins', ['email' => 'rogue@example.com', 'password' => 'rogue-password', 'role' => 'administrator']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->connection()->fetchOne("SELECT COUNT(*) FROM admin_users WHERE email = 'rogue@example.com'"));
    }

    public function testEditorCannotPromoteSelf(): void
    {
        $this->admin('GET', '/api/v1/admin/auth/me');
        $id = $this->intAt($this->data(), 'id');

        $this->admin('PUT', '/api/v1/admin/admins/'.$id, ['role' => 'administrator']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['editor'], $this->connection()->fetchFirstColumn('SELECT role FROM admin_users WHERE id = ?', [$id]));
    }

    /**
     * @return list<array{string, string}> method and path with ids filled in
     */
    private function protectedRoutes(): array
    {
        return array_values(array_filter(
            $this->adminRoutes(),
            fn (array $route): bool => !$this->startsWithAny($route[1], [...self::PUBLIC_PATHS, ...self::SIGN_OUT_PATHS]),
        ));
    }

    /**
     * @return list<array{string, string}>
     */
    private function adminRoutes(): array
    {
        $router = static::getContainer()->get(RouterInterface::class);
        $routes = [];

        foreach ($router->getRouteCollection() as $route) {
            if (!str_starts_with($route->getPath(), '/api/v1/admin/')) {
                continue;
            }

            $path = (string) preg_replace('/\{[^}]+\}/', '999999', $route->getPath());

            foreach ($route->getMethods() as $method) {
                $routes[] = [$method, $path];
            }
        }

        return $routes;
    }

    /**
     * @param list<string> $prefixes
     */
    private function startsWithAny(string $path, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }
}
