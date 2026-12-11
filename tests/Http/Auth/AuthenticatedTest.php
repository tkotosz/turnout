<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Auth;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Auth\Forbidden;
use Turnout\Http\Auth\NotAllowed;
use Turnout\Http\Auth\Unauthenticated;
use Turnout\Http\Auth\Unauthorized;
use Turnout\Http\Routing\Matched;

/** A request with its user keeps what the route read; one without is answered 401, one not allowed 403. */
final class AuthenticatedTest extends TestCase
{
    public function testARequestARouteTookKeepsItsRouteAndParameters(): void
    {
        $request = new Psr17Factory()->createServerRequest('GET', '/orders/7');

        $authenticated = Authenticated::as('ada', new Matched($request, 'GET /orders/{id:int}', ['id' => 7]));

        self::assertSame(
            ['ada', $request, 'GET /orders/{id:int}', ['id' => 7]],
            [$authenticated->user, $authenticated->request, $authenticated->route, $authenticated->params],
        );
        self::assertSame(
            ['', []],
            [Authenticated::as('ada', $request)->route, Authenticated::as('ada', $request)->params],
        );
    }

    public function testUnauthenticatedIsA401WithItsChallenge(): void
    {
        $response = new Unauthorized()(new Unauthenticated('The token is not valid.', 'Bearer realm="api"'));

        self::assertSame(
            [401, 'Bearer realm="api"'],
            [$response->getStatusCode(), $response->getHeaderLine('WWW-Authenticate')],
        );
        self::assertSame(
            ['title' => 'Unauthorized', 'status' => 401, 'detail' => 'The token is not valid.'],
            json_decode((string) $response->getBody(), true),
        );
        self::assertFalse(new Unauthorized()(new Unauthenticated('Sign in first.', ''))->hasHeader('WWW-Authenticate'));
        self::assertSame('Unauthorized', (string) new Unauthorized());
    }

    public function testNotAllowedIsA403(): void
    {
        $response = new Forbidden()(new NotAllowed('This order is not yours.'));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(
            ['title' => 'Forbidden', 'status' => 403, 'detail' => 'This order is not yours.'],
            json_decode((string) $response->getBody(), true),
        );
        self::assertSame('Forbidden', (string) new Forbidden());
    }
}
