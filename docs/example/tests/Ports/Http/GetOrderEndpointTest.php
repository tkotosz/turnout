<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Application\GetOrder\Data\OrderOfUser;
use Example\Application\GetOrder\GetOrder;
use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Example\Presentation\Http\Orders\GetOrderEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The endpoint on its own: the path read into the command, each answer. */
final class GetOrderEndpointTest extends TestCase
{
    public function testThePathIsReadIntoTheCommandTyped(): void
    {
        $getOrder = StandIn::giving(new Order(7, 'ada', 'tea'));

        $answer = self::send(Requests::get('/users/ada/orders/7'), $getOrder);

        self::assertEquals(new OrderOfUser('ada', 7), $getOrder->received());
        self::assertSame(['id' => 7, 'owner' => 'ada', 'what' => 'tea'], Responses::json($answer));
    }

    public function testNoSuchOrderIs404(): void
    {
        $answer = self::send(Requests::get('/users/ada/orders/8'), StandIn::giving(new OrderNotFound(8)));

        self::assertSame(404, Responses::status($answer));
    }

    public function testAPathTheRouteDoesNotMatchIsNotAccepted(): void
    {
        foreach (['/users/ada/orders/seven', '/users/ada'] as $path) {
            $answer = self::send(Requests::get($path), StandIn::giving(new Order(7, 'ada', 'tea')));

            self::assertInstanceOf(NotAccepted::class, $answer);
            self::assertSame('not GET /users/{name}/orders/{id:int}', $answer->reason);
        }
    }

    private static function send(ServerRequestInterface $request, StandIn $getOrder): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->with([GetOrder::class => $getOrder])
            ->run(GetOrderEndpoint::class, $request);
    }
}
