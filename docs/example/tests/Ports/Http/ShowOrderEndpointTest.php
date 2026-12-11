<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Presentation\Http\Orders\ShowOrderEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

final class ShowOrderEndpointTest extends TestCase
{
    public function testThePathsParametersAreReadTyped(): void
    {
        $answer = self::send(Requests::get('/users/ada/orders/7'));

        self::assertSame(['user' => 'ada', 'order' => 7], Responses::json($answer));
    }

    public function testAPathTheRouteDoesNotMatchIsNotAccepted(): void
    {
        foreach (['/users/ada/orders/seven', '/users/ada'] as $path) {
            $answer = self::send(Requests::get($path));

            self::assertInstanceOf(NotAccepted::class, $answer);
            self::assertSame('not GET /users/{name}/orders/{id:int}', $answer->reason);
        }
    }

    public function testAnotherMethodIsNotAcceptedEither(): void
    {
        self::assertInstanceOf(NotAccepted::class, self::send(Requests::to('DELETE', '/users/ada/orders/7')));
    }

    private static function send(ServerRequestInterface $request): mixed
    {
        return TestContainer::create()->get(Pipelines::class)->run(ShowOrderEndpoint::class, $request);
    }
}
