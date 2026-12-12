<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Auth;

use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Turnout\Http\Auth\Session;
use Turnout\Http\Auth\SessionCookie;

/** A session's id travels in a cookie no script reads, sent over HTTPS to this site only. */
final class SessionCookieTest extends TestCase
{
    public function testItIsSetUntilTheSessionEndsAndCleared(): void
    {
        $factory = new Psr17Factory();
        $cookie = SessionCookie::named('session');

        $set = $cookie->set($factory->createResponse(), new Session('abc123', 'user-7', 1_767_225_600));
        $cleared = $cookie->clear($factory->createResponse());

        self::assertSame(
            'session=abc123; Expires=Thu, 01 Jan 2026 00:00:00 GMT; Path=/; HttpOnly; Secure; SameSite=Lax',
            $set->getHeaderLine('Set-Cookie'),
        );
        self::assertSame(
            'session=; Max-Age=0; Path=/; HttpOnly; Secure; SameSite=Lax',
            $cleared->getHeaderLine('Set-Cookie'),
        );
        self::assertSame(
            'sid=; Max-Age=0; Path=/; HttpOnly; SameSite=Lax',
            SessionCookie::named('sid', secure: false)->clear($factory->createResponse())->getHeaderLine('Set-Cookie'),
        );
    }

    public function testItIsReadFromARequest(): void
    {
        $request = new Psr17Factory()->createServerRequest('GET', '/')->withHeader('Cookie', 'session=abc123');

        self::assertSame('abc123', SessionCookie::named('session')->read($request));
    }

    public function testANameACookieCannotHaveIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SessionCookie::named('my session');
    }
}
