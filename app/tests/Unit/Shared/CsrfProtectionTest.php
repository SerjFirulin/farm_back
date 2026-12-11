<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Presentation\Http\Security\CsrfProtection;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class CsrfProtectionTest extends TestCase
{
    private CsrfProtection $csrf;

    protected function setUp(): void
    {
        $this->csrf = new CsrfProtection();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function safeMethods(): iterable
    {
        yield 'GET' => ['GET'];
        yield 'HEAD' => ['HEAD'];
        yield 'OPTIONS' => ['OPTIONS'];
    }

    public function testSafeMethodsNeedNoProof(): void
    {
        foreach (self::safeMethods() as $case => $arguments) {
            try {
                $this->checkSafeMethodsNeedNoProof(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkSafeMethodsNeedNoProof(string $method): void
    {
        self::assertTrue($this->csrf->allows(Request::create('/', $method)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function changingMethods(): iterable
    {
        yield 'POST' => ['POST'];
        yield 'PUT' => ['PUT'];
        yield 'PATCH' => ['PATCH'];
        yield 'DELETE' => ['DELETE'];
        yield 'unusual method' => ['PURGE'];
    }

    public function testChangingMethodsWithoutProofAreRejected(): void
    {
        foreach (self::changingMethods() as $case => $arguments) {
            try {
                $this->checkChangingMethodsWithoutProofAreRejected(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkChangingMethodsWithoutProofAreRejected(string $method): void
    {
        self::assertFalse($this->csrf->allows(Request::create('/', $method)));
    }

    public function testChangingMethodsWithProofAreAllowed(): void
    {
        foreach (self::changingMethods() as $case => $arguments) {
            try {
                $this->checkChangingMethodsWithProofAreAllowed(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkChangingMethodsWithProofAreAllowed(string $method): void
    {
        self::assertTrue($this->csrf->allows($this->withHeaders($method, [CsrfProtection::HEADER => '1'])));
    }

    public function testProofNeedsExactHeaderValue(): void
    {
        foreach (['0', '', 'true', '11', ' 1', 'yes'] as $value) {
            self::assertFalse($this->csrf->hasProof($this->withHeaders('POST', [CsrfProtection::HEADER => $value])), 'Value "'.$value.'"');
        }
    }

    public function testBrowserMarkOfForeignOriginInvalidatesProof(): void
    {
        foreach (['cross-site', 'same-site', 'none'] as $site) {
            self::assertFalse(
                $this->csrf->hasProof($this->withHeaders('POST', [CsrfProtection::HEADER => '1', 'Sec-Fetch-Site' => $site])),
                'Sec-Fetch-Site: '.$site,
            );
        }
    }

    public function testSameOriginRequestAndClientWithoutFetchMetadataAreAccepted(): void
    {
        self::assertTrue($this->csrf->hasProof($this->withHeaders('POST', [CsrfProtection::HEADER => '1', 'Sec-Fetch-Site' => 'same-origin'])));
        self::assertTrue($this->csrf->hasProof($this->withHeaders('POST', [CsrfProtection::HEADER => '1'])));
    }

    public function testFetchMetadataAloneIsNotProof(): void
    {
        self::assertFalse($this->csrf->hasProof($this->withHeaders('POST', ['Sec-Fetch-Site' => 'same-origin'])));
    }

    /**
     * @param array<string, string> $headers
     */
    private function withHeaders(string $method, array $headers): Request
    {
        $request = Request::create('/', $method);

        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return $request;
    }
}
