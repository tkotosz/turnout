<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Application\GetMyOrder\Data\MyOrder;
use Example\Application\GetMyOrder\GetMyOrder;
use Example\Domain\NotYourOrder;
use Example\Domain\Order;
use Example\Presentation\Http\Auth\MyOrderEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The endpoint on its own: the token read, the command made of who asks, each answer. */
final class MyOrderEndpointTest extends TestCase
{
    public function testWithoutATokenItIs401AndTheUseCaseNeverRuns(): void
    {
        $getMyOrder = StandIn::giving(new Order(7, 'ada', 'tea'));

        $answer = self::send(Requests::get('/orders/7'), $getMyOrder);

        self::assertSame(401, Responses::status($answer));
        self::assertSame('Bearer', Responses::of($answer)->getHeaderLine('WWW-Authenticate'));
        self::assertSame('Send a bearer token.', Responses::problem($answer)['detail']);
        $this->expectExceptionMessage('never ran');
        $getMyOrder->received();
    }

    public function testTheTokensUserAsksForTheirOrder(): void
    {
        $getMyOrder = StandIn::giving(new Order(7, 'ada', 'tea'));

        $answer = self::send(Requests::withToken(Requests::get('/orders/7'), 't-ada'), $getMyOrder);

        self::assertEquals(new MyOrder('ada', 7), $getMyOrder->received());
        self::assertSame(200, Responses::status($answer));
    }

    public function testSomeoneElsesOrderIs403(): void
    {
        $answer = self::send(
            Requests::withToken(Requests::get('/orders/8'), 't-ada'),
            StandIn::giving(new NotYourOrder(8)),
        );

        self::assertSame(403, Responses::status($answer));
        self::assertSame('This order is not yours.', Responses::problem($answer)['detail']);
    }

    private static function send(ServerRequestInterface $request, StandIn $getMyOrder): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->with([GetMyOrder::class => $getMyOrder])
            ->run(MyOrderEndpoint::class, $request);
    }
}
