<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Throwable;
use Turnout\Http\Handler;
use Turnout\Http\Middleware;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\Routing\RouteLabel;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\NoneAccepted;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Tests\Documents;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

/** Each request's run kept at the edge, labeled with the route it took, never its path. */
final class TracedEdgeTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/turnout-edge-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob("$this->folder/*/*.json") ?: [] as $file) {
            Documents::assertValidJson((string) file_get_contents($file));
            unlink($file);
        }
        array_map(rmdir(...), glob("$this->folder/*", GLOB_ONLYDIR) ?: []);
        if (is_dir($this->folder)) {
            rmdir($this->folder);
        }
    }

    public function testEachRequestIsKeptLabeledWithTheRouteItTook(): void
    {
        $traces = new Traces($this->folder, Keep::Every);
        $handler = new Handler(self::app(), traces: $traces);

        $handler->handle(self::request('GET', '/users/ada/orders/7'));
        $handler->handle(self::request('GET', '/nowhere/ada'));

        self::assertSame(
            ['GET (no route)', 'GET /users/{name}/orders/{id:int}'],
            array_column($traces->runs('Shop'), 'label'),
            'newest first; no path in either',
        );
    }

    public function testFailuresOnlyKeepsTheRequestsWhereSomethingBroke(): void
    {
        $traces = new Traces($this->folder, Keep::Failures);
        $handler = new Handler(self::app(), traces: $traces);

        $answers = array_map(
            static fn (string $path): int => $handler->handle(self::request('GET', $path))->getStatusCode(),
            ['/users/ada/orders/7', '/nowhere', '/users/ada/orders/0'],
        );

        self::assertSame([200, 404, 500], $answers);
        $runs = $traces->runs('Shop');
        self::assertSame(
            [['GET /users/{name}/orders/{id:int}', true]],
            array_map(static fn (array $run): array => [$run['label'], $run['failed']], $runs),
        );
    }

    public function testTheObserverGivenIsStillToldAboutEveryStage(): void
    {
        $observer = new class implements Observer {
            public int $gave = 0;

            public function started(StepDescription $step, mixed $input): void
            {
            }

            public function gave(StepDescription $step, mixed $output): void
            {
                $this->gave++;
            }

            public function failed(StepDescription $step, Throwable $exception): void
            {
            }
        };
        $traces = new Traces($this->folder, Keep::Every);

        new Handler(self::app(), $observer, $traces)->handle(self::request('GET', '/users/ada/orders/7'));

        self::assertGreaterThan(0, $observer->gave);
        self::assertCount(1, $traces->runs('Shop'));
    }

    public function testAMiddlewareKeepsTheRequestsItAnswersNotThoseItHandsOn(): void
    {
        $factory = new Psr17Factory();
        $respond = new Respond($factory, $factory);
        $orders = Pipeline::for(ServerRequestInterface::class, 'Orders')
            ->pipe(Route::get('/orders/{id:int}'))
            ->pipe(static fn (Matched $m): ResponseInterface => $respond->text(200, "order {$m->params['id']}"))
            ->pipeError(new ServerError($respond->text(500, 'broken')));
        $traces = new Traces($this->folder, Keep::Every);
        $middleware = new Middleware($orders, traces: $traces);
        $rest = new class ($respond) implements RequestHandlerInterface {
            public function __construct(private Respond $respond)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->respond->text(404, 'elsewhere');
            }
        };

        $answers = [
            (string) $middleware->process(self::request('GET', '/orders/7'), $rest)->getBody(),
            (string) $middleware->process(self::request('GET', '/users/ada'), $rest)->getBody(),
        ];

        self::assertSame(['order 7', 'elsewhere'], $answers);
        self::assertSame(['GET /orders/{id:int}'], array_column($traces->runs('Orders'), 'label'));
    }

    public function testTheLabelIsTheLastRouteTaken(): void
    {
        $request = self::request('GET', '/shop/orders/7');
        $step = Pipeline::for(ServerRequestInterface::class)
            ->pipe(static fn (ServerRequestInterface $r): ServerRequestInterface => $r)
            ->describe()
            ->steps[0];
        $label = new RouteLabel();
        self::assertSame('GET (no route)', $label->of($request));

        $label->gave($step, new Matched($request, 'GET /shop/{rest}', []));
        $label->gave($step, new Matched($request, 'GET /shop/orders/{id:int}', ['id' => 7]));

        self::assertSame('GET /shop/orders/{id:int}', $label->of($request), 'a route inside a route: the more precise');
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    private static function app(): Pipeline
    {
        $factory = new Psr17Factory();
        $respond = new Respond($factory, $factory);

        return Pipeline::for(ServerRequestInterface::class, 'Shop')
            ->pipe(Pipeline::choose(
                Pipeline::for(ServerRequestInterface::class, 'Show an order')
                    ->pipe(Route::get('/users/{name}/orders/{id:int}'))
                    ->pipe(
                        static fn (Matched $m): ResponseInterface => $m->params['id'] === 0
                            ? throw new RuntimeException('no order 0')
                            : $respond->text(200, "order {$m->params['id']}"),
                    ),
            ))
            ->pipeError(static fn (NoneAccepted $e): ResponseInterface => $respond->text(404, 'not found'))
            ->pipeError(new ServerError($respond->text(500, 'broken')));
    }

    private static function request(string $method, string $uri): ServerRequestInterface
    {
        return new Psr17Factory()->createServerRequest($method, $uri);
    }
}
