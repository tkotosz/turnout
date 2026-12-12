<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Auth;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Auth\NotAllowed;
use Turnout\Http\Auth\SameOrigin;
use Turnout\Http\Routing\Matched;

/** A request changing something passes when it is of this site, or not a browser's; a cross-site one does not. */
final class SameOriginTest extends TestCase
{
    public function testASafeMethodPasses(): void
    {
        self::assertTrue(SameOrigin::allows(self::request('GET', ['Sec-Fetch-Site' => 'cross-site'])));
        self::assertTrue(SameOrigin::allows(self::request('HEAD', ['Origin' => 'https://evil.example'])));
    }

    public function testFetchMetadataDecidesWhenThereIsSome(): void
    {
        self::assertTrue(SameOrigin::allows(self::request('POST', ['Sec-Fetch-Site' => 'same-origin'])));
        self::assertTrue(SameOrigin::allows(self::request('POST', ['Sec-Fetch-Site' => 'none'])));
        self::assertFalse(SameOrigin::allows(self::request('POST', ['Sec-Fetch-Site' => 'same-site'])));
        self::assertFalse(SameOrigin::allows(
            self::request('DELETE', ['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'https://app.example']),
        ));
    }

    public function testOtherwiseTheOriginIsComparedWithTheHost(): void
    {
        self::assertTrue(SameOrigin::allows(self::request('POST', ['Origin' => 'https://app.example'])));
        self::assertTrue(SameOrigin::allows(
            self::request('POST', ['Origin' => 'http://localhost:8080', 'Host' => 'localhost:8080']),
        ));
        self::assertFalse(SameOrigin::allows(self::request('POST', ['Origin' => 'https://evil.example'])));
        self::assertFalse(SameOrigin::allows(self::request('POST', ['Origin' => 'null'])));
    }

    public function testMethodsHeadersAndHostsAreReadInAnyCase(): void
    {
        self::assertTrue(SameOrigin::allows(self::request('get', ['Sec-Fetch-Site' => 'cross-site'])));
        self::assertTrue(SameOrigin::allows(self::request('POST', ['Sec-Fetch-Site' => 'Same-Origin'])));
        self::assertTrue(SameOrigin::allows(
            self::request('POST', ['Origin' => 'https://App.Example', 'Host' => 'app.example']),
        ));
        self::assertTrue(SameOrigin::allows(
            self::request('POST', ['Origin' => 'https://app.example', 'Host' => 'APP.example']),
        ));
    }

    public function testARequestWithNeitherIsNotABrowsersAndPasses(): void
    {
        self::assertTrue(SameOrigin::allows(self::request('POST')));
    }

    public function testTheStepGivesOnWhatCameInOrNotAllowed(): void
    {
        $matched = new Matched(self::request('POST', ['Origin' => 'https://app.example']), 'POST /x', []);

        self::assertSame($matched, new SameOrigin()($matched));
        self::assertInstanceOf(
            NotAllowed::class,
            new SameOrigin()(self::request('POST', ['Sec-Fetch-Site' => 'cross-site'])),
        );
        self::assertSame('Same origin', (string) new SameOrigin());
    }

    /** @param array<string, string> $headers */
    private static function request(string $method, array $headers = []): ServerRequestInterface
    {
        $request = new Psr17Factory()->createServerRequest($method, 'https://app.example/orders');
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request;
    }
}
