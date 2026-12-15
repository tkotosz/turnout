<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Turnout\Http\Routing\RouteLabel;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\ObservedRun;
use Turnout\Trace\Observers;
use Turnout\Trace\Traces;

/**
 * A pipeline mounted in a PSR-15 middleware stack (an existing application, one route at a time):
 * it answers the requests it takes, and hands the others to the next handler. A request it does
 * not take is one it gives `NotAccepted` for, as a choice of `Pipeline::choose()` does.
 */
final readonly class Middleware implements MiddlewareInterface
{
    /**
     * @param Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted> $app
     * @param Observer|null $observer told about every stage of every request's run; of the run as
     *                                a whole when it observes runs
     * @param Traces|null $traces keeps the run of each request it answers (every one, or the
     *                            failures), labeled with the route it took; a request it hands on
     *                            is not its own: not kept
     */
    public function __construct(
        private Pipeline $app,
        private ?Observer $observer = null,
        private ?Traces $traces = null,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $answer = $this->traces === null
            ? ObservedRun::run($this->app->describe()->name, $this->app, $request, $this->observer)
            : $this->traced($this->traces, $request);

        return $answer instanceof NotAccepted ? $handler->handle($request) : $answer;
    }

    /** @return ResponseInterface|NotAccepted */
    private function traced(Traces $traces, ServerRequestInterface $request): ResponseInterface|NotAccepted
    {
        $route = new RouteLabel();

        return $traces->run(
            $this->app->describe()->name,
            $this->app,
            $request,
            label: static fn (): string => $route->of($request),
            observer: $this->observer === null ? $route : new Observers($route, $this->observer),
            keepIf: static fn (ResponseInterface|NotAccepted $answer): bool => !$answer instanceof NotAccepted,
        );
    }
}
