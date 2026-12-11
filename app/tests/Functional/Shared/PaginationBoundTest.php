<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared;

use App\Shared\Presentation\Http\Request\PaginationQuery;
use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-025: every list built on PaginationQuery rejects a page above the upper bound with 422 instead of failing with 500.
 */
final class PaginationBoundTest extends CatalogAdminTestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function lists(): iterable
    {
        foreach ([
            '/api/v1/games/lineage-2/servers' => false,
            '/api/v1/news' => false,
            '/api/v1/admin/users' => true,
            '/api/v1/admin/feedback' => true,
            '/api/v1/admin/seo' => true,
            '/api/v1/admin/games' => true,
            '/api/v1/admin/servers' => true,
            '/api/v1/admin/server-groups' => true,
            '/api/v1/admin/attribute-templates' => true,
            '/api/v1/admin/placements' => true,
            '/api/v1/admin/news' => true,
            '/api/v1/admin/pages' => true,
            '/api/v1/admin/content-blocks' => true,
            '/api/v1/admin/media' => true,
            '/api/v1/admin/admins' => true,
            '/api/v1/admin/action-log' => true,
        ] as $path => $admin) {
            yield $path => [$path, $admin];
        }
    }

    #[DataProvider('lists')]
    public function testPageAboveBoundIsValidationError(string $path, bool $admin): void
    {
        $this->createGame();
        $token = $this->administratorToken();

        foreach ([(string) (PaginationQuery::MAX_PAGE + 1), '999999999999999999', '99999999999999999999999'] as $page) {
            $this->request('GET', $path.'?page='.$page, token: $admin ? $token : null);
            self::assertResponseStatusCodeSame(422, $path.' page='.$page);
            self::assertSame('validation_failed', $this->errorCode());
            self::assertContains('page', $this->violationFields());
        }
    }

    #[DataProvider('lists')]
    public function testBoundaryAndZeroPageBehaviour(string $path, bool $admin): void
    {
        $this->createGame();
        $token = $this->administratorToken();

        $this->request('GET', $path.'?page='.PaginationQuery::MAX_PAGE, token: $admin ? $token : null);
        self::assertNotSame(500, $this->client->getResponse()->getStatusCode(), $path);
        if (422 === $this->client->getResponse()->getStatusCode()) {
            self::assertNotContains('page', $this->violationFields(), $path);
        } else {
            self::assertResponseIsSuccessful();
            self::assertSame([], $this->data(), 'The page after the last one is empty.');
        }

        $this->request('GET', $path.'?page=0', token: $admin ? $token : null);
        self::assertResponseStatusCodeSame(422, $path);
        self::assertContains('page', $this->violationFields());

        $this->request('GET', $path.'?page=1', token: $admin ? $token : null);
        self::assertResponseIsSuccessful($path);
    }
}
