<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Application\AddRows\AddRows;
use Example\Application\AddRows\Data\NewRows;
use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Example\Domain\OrderRow;
use Example\Presentation\Http\AddRows\AddRowsEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The endpoint on its own: the route's number and the list body read into one command, each answer. */
final class AddRowsEndpointTest extends TestCase
{
    public function testTheRouteAndTheListAreReadIntoTheCommand(): void
    {
        $rows = [new OrderRow('tea', 2), new OrderRow('milk')];
        $addRows = StandIn::giving(new Order(7, 'ada', 'tea', $rows));

        $answer = self::send(
            Requests::json('/orders/7/rows', [['product' => 'tea', 'quantity' => 2], ['product' => 'milk']]),
            $addRows,
        );

        self::assertEquals(new NewRows(7, $rows), $addRows->received());
        self::assertSame(['order' => 7, 'rows' => 2], Responses::json($answer));
    }

    public function testAProblemIsByItsRow(): void
    {
        $answer = self::send(
            Requests::json('/orders/7/rows', [['product' => 'tea'], ['product' => 'milk', 'quantity' => 0]]),
            StandIn::giving(new Order(7, 'ada', 'tea')),
        );

        self::assertSame(422, Responses::status($answer));
        self::assertSame(
            ['1.quantity' => 'The value given is not a valid positive integer.'],
            Responses::problem($answer)['errors'],
        );
    }

    public function testNoSuchOrderIs404(): void
    {
        $answer = self::send(
            Requests::json('/orders/9/rows', [['product' => 'tea']]),
            StandIn::giving(new OrderNotFound(9)),
        );

        self::assertSame(404, Responses::status($answer));
    }

    private static function send(ServerRequestInterface $request, StandIn $addRows): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->with([AddRows::class => $addRows])
            ->run(AddRowsEndpoint::class, $request);
    }
}
