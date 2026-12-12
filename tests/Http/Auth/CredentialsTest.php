<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Auth;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Auth\Credentials;

/** A credential is read from where the request carries it; a missing or empty one is none. */
final class CredentialsTest extends TestCase
{
    public function testABearerToken(): void
    {
        self::assertSame(
            'abc.DEF-1_2~3+4/5==',
            Credentials::bearer(self::request(['Authorization' => 'Bearer abc.DEF-1_2~3+4/5=='])),
        );
        self::assertSame('t', Credentials::bearer(self::request(['Authorization' => 'bearer t'])));
        self::assertNull(Credentials::bearer(self::request(['Authorization' => 'Basic dTpw'])));
        self::assertNull(Credentials::bearer(self::request(['Authorization' => 'NotBearer t'])), 'Bearer first');
        self::assertNull(Credentials::bearer(self::request(['Authorization' => 'Bearer '])));
        self::assertNull(Credentials::bearer(self::request(['Authorization' => 'Bearer a b'])));
        self::assertNull(Credentials::bearer(self::request()));
    }

    public function testAHeaderOfTheApplications(): void
    {
        self::assertSame('k-1', Credentials::header(self::request(['X-Api-Key' => ' k-1 ']), 'X-Api-Key'));
        self::assertNull(Credentials::header(self::request(['X-Api-Key' => '']), 'X-Api-Key'));
        self::assertNull(Credentials::header(self::request(['X-Api-Key' => ['a', 'b']]), 'X-Api-Key'));
        self::assertNull(Credentials::header(self::request(), 'X-Api-Key'));
    }

    public function testACookieFromWhatTheServerParsedOrTheHeader(): void
    {
        self::assertSame(
            'id-1',
            Credentials::cookie(self::request()->withCookieParams(['session' => 'id-1']), 'session'),
        );
        self::assertSame(
            'id 2',
            Credentials::cookie(self::request(['Cookie' => 'theme=dark; session=id%202']), 'session'),
        );
        self::assertNull(Credentials::cookie(self::request(['Cookie' => 'theme=dark; session=']), 'session'));
        self::assertNull(Credentials::cookie(self::request(['Cookie' => 'sessions=x']), 'session'));
        $equals = self::request(['Cookie' => 'session=a=b']);
        $twice = self::request(['Cookie' => 'session=1; session=2']);
        self::assertSame('a=b', Credentials::cookie($equals, 'session'), 'an = in it');
        self::assertSame('1', Credentials::cookie($twice, 'session'), 'the first');
    }

    /** @param array<string, string|list<string>> $headers */
    private static function request(array $headers = []): ServerRequestInterface
    {
        $request = new Psr17Factory()->createServerRequest('GET', '/');
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request;
    }
}
