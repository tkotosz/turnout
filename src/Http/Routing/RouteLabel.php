<?php

declare(strict_types=1);

namespace Turnout\Http\Routing;

use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\Observer;

/**
 * Told about a run, remembers the route the request took: the last `Matched` a stage gave (a route
 * inside a route's pipeline is the more precise one). Its label names the route, never the path
 * (a path may hold personal data: `/users/ada`): `GET /users/{name}`, or `GET (no route)`.
 * One per run.
 */
final class RouteLabel implements Observer
{
    private ?string $route = null;

    #[NoThrow]
    public function started(StepDescription $step, mixed $input): void
    {
    }

    #[NoThrow]
    public function gave(StepDescription $step, mixed $output): void
    {
        if ($output instanceof Matched) {
            $this->route = $output->route;
        }
    }

    #[NoThrow]
    public function failed(StepDescription $step, Throwable $exception): void
    {
    }

    /** The route the request took, or its method and `(no route)`. */
    public function of(ServerRequestInterface $request): string
    {
        return $this->route ?? strtoupper($request->getMethod()) . ' (no route)';
    }
}
