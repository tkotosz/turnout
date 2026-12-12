<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Routing;

use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Http\Handler;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\OtherMethod;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Export\PipelineExport;
use Turnout\Pipeline\NoneAccepted;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** A route takes the requests of its method and path, with their parameters typed; it hands on the others. */
final class RouteTest extends TestCase
{
    public function testARequestOfItsMethodAndPathIsTakenWithItsParameters(): void
    {
        $request = self::request('GET', '/users/ada/orders/7?full=1');

        $matched = Route::get('/users/{name}/orders/{id:int}')($request);

        self::assertInstanceOf(Matched::class, $matched);
        self::assertSame(
            [$request, 'GET /users/{name}/orders/{id:int}', ['name' => 'ada', 'id' => 7]],
            [$matched->request, $matched->route, $matched->params],
        );
    }

    public function testAnIntParameterIsDigitsOnly(): void
    {
        $route = Route::get('/orders/{id:int}');

        self::assertInstanceOf(NotAccepted::class, $route(self::request('GET', '/orders/12abc')));
        $lineAfter = $route(self::request('GET', '/orders/12%0A'));
        self::assertInstanceOf(NotAccepted::class, $lineAfter, 'not a line after it');
    }

    public function testAnotherMethodOrPathIsNotAccepted(): void
    {
        $route = Route::post('/users');

        self::assertInstanceOf(NotAccepted::class, $route(self::request('GET', '/users')));
        self::assertInstanceOf(NotAccepted::class, $route(self::request('POST', '/users/ada')));
        self::assertSame('not POST /users', $route(self::request('GET', '/users'))->reason ?? null);
        self::assertEquals(
            new NotAccepted('not POST /users', new OtherMethod('POST')),
            $route(self::request('GET', '/users')),
            'its path, another method: said why',
        );
        self::assertEquals(
            new NotAccepted('not POST /users'),
            $route(self::request('POST', '/users/ada')),
            'another path: no more said',
        );
    }

    public function testNoRouteForTheMethodIs405WithTheMethodsThePathHas(): void
    {
        $app = Pipeline::for(ServerRequestInterface::class, 'App')
            ->pipe(Pipeline::choose(
                Pipeline::for(ServerRequestInterface::class, 'list')
                    ->pipe(Route::get('/users'))
                    ->pipe(#[NoThrow] static fn (Matched $m): string => 'list'),
                Pipeline::for(ServerRequestInterface::class, 'create')
                    ->pipe(Route::post('/users'))
                    ->pipe(#[NoThrow] static fn (Matched $m): string => 'create'),
                Pipeline::for(ServerRequestInterface::class, 'one')
                    ->pipe(Route::delete('/users/{name}'))
                    ->pipe(#[NoThrow] static fn (Matched $m): string => 'one'),
            ))
            ->pipeError(new NoSuchRoute(new Respond()));

        $put = $app(self::request('PUT', '/users'));
        self::assertInstanceOf(ResponseInterface::class, $put);
        self::assertSame(
            [405, 'GET, HEAD, POST', '{"title":"Method Not Allowed","status":405}'],
            [$put->getStatusCode(), $put->getHeaderLine('Allow'), (string) $put->getBody()],
        );
        $nowhere = $app(self::request('GET', '/nowhere'));
        self::assertInstanceOf(ResponseInterface::class, $nowhere);
        self::assertSame([404, ''], [$nowhere->getStatusCode(), $nowhere->getHeaderLine('Allow')]);
    }

    public function testTheMethodsAllowedAreEachSaidOnceInOrderHeadOnlyWithGet(): void
    {
        $route = static fn (Route $route): Pipeline => Pipeline::for(ServerRequestInterface::class, (string) $route)
            ->pipe($route)
            ->pipe(#[NoThrow] static fn (Matched $m): string => 'answered');
        $app = Pipeline::for(ServerRequestInterface::class, 'App')
            ->pipe(Pipeline::choose(
                $route(Route::post('/items')),
                $route(Route::get('/items')),
                $route(Route::get('/items')),
                $route(Route::delete('/items')),
                $route(Route::post('/orders')),
                $route(Route::delete('/orders')),
            ))
            ->pipeError(new NoSuchRoute(new Respond()));

        $items = $app(self::request('PUT', '/items'));
        $orders = $app(self::request('PUT', '/orders'));

        self::assertInstanceOf(ResponseInterface::class, $items);
        self::assertInstanceOf(ResponseInterface::class, $orders);
        self::assertSame('DELETE, GET, HEAD, POST', $items->getHeaderLine('Allow'));
        self::assertSame('DELETE, POST', $orders->getHeaderLine('Allow'), 'no GET: no HEAD');
    }

    public function testAGetRouteTakesHeadAndAMethodIsCaseInsensitive(): void
    {
        self::assertInstanceOf(Matched::class, Route::get('/')(self::request('HEAD', '/')));
        self::assertInstanceOf(NotAccepted::class, Route::post('/')(self::request('HEAD', '/')));
        self::assertInstanceOf(Matched::class, Route::of('options', '/')(self::request('OPTIONS', '/')));
        self::assertSame('PURGE /cache', (string) Route::of('purge', '/cache'));
    }

    public function testEveryMethodHasItsRoute(): void
    {
        self::assertSame(
            ['GET /', 'POST /', 'PUT /', 'PATCH /', 'DELETE /'],
            [
                (string) Route::get('/'),
                (string) Route::post('/'),
                (string) Route::put('/'),
                (string) Route::patch('/'),
                (string) Route::delete('/'),
            ],
        );
    }

    public function testOnTheBoardARouteIsTitledByItsMethodAndPattern(): void
    {
        $document = PipelineExport::of(
            Pipeline::for(ServerRequestInterface::class, 'Show')->pipe(Route::get('/users/{name}'))->describe(),
        );

        self::assertSame('GET /users/{name}', $document['stages'][0]['title'] ?? null);
    }

    public function testOnTheBoardARouteGivesItsParametersTypedFromItsPattern(): void
    {
        $value = static fn (Route $route): mixed => PipelineExport::of(
            Pipeline::for(ServerRequestInterface::class, 'Show')->pipe($route)->describe(),
        )['stages'][0]['value'] ?? null;

        self::assertSame(
            ['Matched<array{name: non-empty-string, id: int}>'],
            $value(Route::get('/users/{name}/orders/{id:int}')),
        );
        self::assertSame(['Matched<array{}>'], $value(Route::get('/')));
        self::assertSame(
            'Turnout\\Http\\Routing\\Matched<array{id: int}>|Turnout\\Pipeline\\NotAccepted',
            Route::get('/{id:int}')->outputType(),
        );
    }

    public function testAMethodThatIsNotOneIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Route::of('NOT ONE', '/');
    }

    public function testRoutesInAChooseAnswerTheirRequestsAndNoneIsA404(): void
    {
        $respond = new Respond(new Psr17Factory(), new Psr17Factory());
        $app = Pipeline::for(ServerRequestInterface::class, 'App')
            ->pipe(Pipeline::choose(
                Pipeline::for(ServerRequestInterface::class, 'Show an order')
                    ->pipe(Route::get('/users/{name}/orders/{id:int}'))
                    ->pipe(static fn (Matched $m): ResponseInterface => $respond->text(200, self::order($m))),
                Pipeline::for(ServerRequestInterface::class, 'Create a user')
                    ->pipe(Route::post('/users'))
                    ->pipe(static fn (Matched $m): ResponseInterface => $respond->text(201, 'created')),
            ))
            ->pipeError(static fn (NoneAccepted $e): ResponseInterface => $respond->text(404, 'not found'))
            ->pipeError(new ServerError($respond->text(500, 'broken')));
        $handler = new Handler($app);

        $answers = array_map(
            static fn (array $request): string => (string) $handler->handle(self::request(...$request))->getBody(),
            [['GET', '/users/ada/orders/7'], ['POST', '/users'], ['GET', '/users/ada/orders/x'], ['DELETE', '/users']],
        );

        self::assertSame(['order 7 of ada', 'created', 'not found', 'not found'], $answers);
    }

    /** @param Matched<array{name: string, id: int}> $matched */
    #[NoThrow]
    private static function order(Matched $matched): string
    {
        return "order {$matched->params['id']} of {$matched->params['name']}";
    }

    private static function request(string $method, string $uri): ServerRequestInterface
    {
        return new Psr17Factory()->createServerRequest($method, $uri);
    }
}
