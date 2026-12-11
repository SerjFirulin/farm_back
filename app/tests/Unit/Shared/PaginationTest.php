<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaginationTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function offsets(): iterable
    {
        yield 'first page' => [1, 20, 0];
        yield 'second page' => [2, 20, 20];
        yield 'page of one item' => [7, 1, 6];
        yield 'maximum size' => [3, PageRequest::MAX_PER_PAGE, 200];
    }

    #[DataProvider('offsets')]
    public function testOffset(int $page, int $perPage, int $expected): void
    {
        $request = new PageRequest($page, $perPage);

        self::assertSame($expected, $request->offset());
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function invalidRequests(): iterable
    {
        yield 'page zero' => [0, 20];
        yield 'negative page' => [-1, 20];
        yield 'per page zero' => [1, 0];
        yield 'negative per page' => [1, -5];
        yield 'per page above maximum' => [1, PageRequest::MAX_PER_PAGE + 1];
    }

    #[DataProvider('invalidRequests')]
    public function testRejectsOutOfRangeValues(int $page, int $perPage): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PageRequest($page, $perPage);
    }

    public function testPageKeepsItemsTotalAndRequest(): void
    {
        $request = new PageRequest(2, 2);
        $page = new Page(['c', 'd'], 5, $request);

        self::assertSame(['c', 'd'], $page->items);
        self::assertSame(5, $page->total);
        self::assertSame($request, $page->request);
    }
}
