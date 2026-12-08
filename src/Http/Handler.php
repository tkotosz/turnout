<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Turnout\Http\Routing\RouteLabel;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Observers;
use Turnout\Trace\Traces;

/**
 * An application written as one pipeline, run for every request: a PSR-15 request handler, for
 * any PSR-7 implementation and any server speaking PSR-15 (a front controller, a worker). The
 * pipeline answers every request with a response: PHPStan refuses one with an error left
 * unanswered (`Pipeline<ServerRequestInterface, ResponseInterface, never>`).
 */
final readonly class Handler implements RequestHandlerInterface
{
    /**
     * @param Pipeline<ServerRequestInterface, ResponseInterface, never> $app
     * @param Observer|null $observer told about every stage of every request's run (one that keeps
     *                                no state of a run: a logger, metrics)
     * @param Traces|null $traces keeps each request's run (every one, or the failures), under the
     *                            application's name, labeled with the route it took
     *                            (`GET /users/{name}`), never its path
     */
    public function __construct(
        private Pipeline $app,
        private ?Observer $observer = null,
        private ?Traces $traces = null,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $response = $this->traces === null ? $this->app->run($request, $this->observer) : $this->traced($this->traces, $request);
        // @phpstan-ignore instanceof.alwaysTrue (the type says a response; checked for code PHPStan did not see)
        if (!$response instanceof ResponseInterface) {
            throw new \LogicException(sprintf('The application %s ended with %s, not a response: an error no handler answers', $this->app->describe()->name, get_debug_type($response)));
        }

        return $response;
    }

    /** @return ResponseInterface what the application's type says (checked by handle()) */
    private function traced(Traces $traces, ServerRequestInterface $request): mixed
    {
        $route = new RouteLabel();

        return $traces->run(
            $this->app->describe()->name,
            $this->app,
            $request,
            label: static fn (): string => $route->of($request),
            observer: $this->observer === null ? $route : new Observers($route, $this->observer),
        );
    }
}
