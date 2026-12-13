<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Domain\Locale;
use App\Shared\Presentation\Http\RequestLocale;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class RequestLocaleTest extends TestCase
{
    public function testUsesLocaleOfCurrentRequest(): void
    {
        self::assertSame(Locale::En, $this->current('en'));
        self::assertSame(Locale::Ru, $this->current('ru'));
    }

    public function testUnsupportedLocaleFallsBackToDefault(): void
    {
        self::assertSame(Locale::Ru, $this->current('de'));
        self::assertSame(Locale::En, $this->current('de', 'en'));
        self::assertSame(Locale::Ru, $this->current('EN'), 'Locale codes are case sensitive.');
    }

    public function testWithoutRequestDefaultIsUsed(): void
    {
        self::assertSame(Locale::Ru, (new RequestLocale(new RequestStack(), 'ru'))->current());
        self::assertSame(Locale::En, (new RequestLocale(new RequestStack(), 'en'))->current());
    }

    private function current(string $requestLocale, string $default = 'ru'): Locale
    {
        $request = Request::create('/');
        $request->setLocale($requestLocale);
        $stack = new RequestStack();
        $stack->push($request);

        return (new RequestLocale($stack, $default))->current();
    }
}
