<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Routing;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Handler;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Export\PipelineExport;
use Turnout\Pipeline\NoneAccepted;
use Turnout\Pipeline\NotAccepted;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\Pipeline;

/** A route takes the requests of its method and path, with their parameters typed; it hands on the others. */
final class RouteTest extends TestCase
{
    public function testARequestOfItsMethodAndPathIsTakenWithItsParameters(): void
    {
        $request = self::request('GET', '/users/ada/orders/7?full=1');

        $matched = Route::get('/users/{name}/orders/{id:int}')($request);

        self::assertInstanceOf(Matched::class, $matched);
        self::assertSame([$request, 'GET /users/{name}/orders/{id:int}', ['name' => 'ada', 'id' => 7]], [$matched->request, $matched->route, $matched->params]);
    }

    public function testAnotherMethodOrPathIsNotAccepted(): void
    {
        $route = Route::post('/users');

        self::assertInstanceOf(NotAccepted::class, $route(self::request('GET', '/users')));
        self::assertInstanceOf(NotAccepted::class, $route(self::request('POST', '/users/ada')));
        self::assertSame('not POST /users', $route(self::request('GET', '/users'))->reason ?? null);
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
            [(string) Route::get('/'), (string) Route::post('/'), (string) Route::put('/'), (string) Route::patch('/'), (string) Route::delete('/')],
        );
    }

    public function testOnTheBoardARouteIsTitledByItsMethodAndPattern(): void
    {
        $document = PipelineExport::of(Pipeline::for(ServerRequestInterface::class, 'Show')->pipe(Route::get('/users/{name}'))->describe());

        self::assertSame('GET /users/{name}', $document['stages'][0]['title'] ?? null);
    }

    public function testOnTheBoardARouteGivesItsParametersTypedFromItsPattern(): void
    {
        $value = static fn (Route $route): mixed => PipelineExport::of(Pipeline::for(ServerRequestInterface::class, 'Show')->pipe($route)->describe())['stages'][0]['value'] ?? null;

        self::assertSame(['Matched<array{name: non-empty-string, id: int}>'], $value(Route::get('/users/{name}/orders/{id:int}')));
        self::assertSame(['Matched<array{}>'], $value(Route::get('/')));
        self::assertSame('Turnout\\Http\\Routing\\Matched<array{id: int}>|Turnout\\Pipeline\\NotAccepted', Route::get('/{id:int}')->outputType());
    }

    public function testAMethodThatIsNotOneIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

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
