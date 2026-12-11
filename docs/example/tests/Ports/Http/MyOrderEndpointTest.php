<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Presentation\Http\Auth\MyOrderEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

final class MyOrderEndpointTest extends TestCase
{
    public function testWithoutATokenItIs401(): void
    {
        $answer = self::send(Requests::get('/orders/7'));

        self::assertSame(401, Responses::status($answer));
        self::assertSame('Bearer', Responses::of($answer)->getHeaderLine('WWW-Authenticate'));
        self::assertSame('Send a bearer token.', Responses::problem($answer)['detail']);
    }

    public function testTheMembersOwnOrderIsShown(): void
    {
        $answer = self::send(Requests::withToken(Requests::get('/orders/7'), 't-ada'));

        self::assertSame("Order 7, ada's.", (string) Responses::of($answer)->getBody());
    }

    public function testSomeoneElsesOrderIs403(): void
    {
        $answer = self::send(Requests::withToken(Requests::get('/orders/8'), 't-ada'));

        self::assertSame(403, Responses::status($answer));
        self::assertSame('This order is not yours.', Responses::problem($answer)['detail']);
    }

    private static function send(ServerRequestInterface $request): mixed
    {
        return TestContainer::create()->get(Pipelines::class)->run(MyOrderEndpoint::class, $request);
    }
}
