<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Middleware;

use Psr\Http\Server\MiddlewareInterface;
use Turnout\Http\Middlewares;

/** The middleware a test lists, in its order. */
final readonly class Listed implements Middlewares
{
    /** @param list<class-string<MiddlewareInterface>> $classes */
    public function __construct(private array $classes)
    {
    }

    public function middlewares(): array
    {
        return $this->classes;
    }
}
