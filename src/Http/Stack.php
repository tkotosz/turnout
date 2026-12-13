<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * PSR-15 middleware in front of a handler: the request goes through them in order, the first one
 * first, then to the handler. A middleware may answer without passing the request on.
 */
final readonly class Stack implements RequestHandlerInterface
{
    /** @param list<MiddlewareInterface> $middlewares */
    public function __construct(private array $middlewares, private RequestHandlerInterface $handler)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->middlewares === []) {
            return $this->handler->handle($request);
        }
        [$first, $rest] = [$this->middlewares[0], array_slice($this->middlewares, 1)];

        return $first->process($request, new self($rest, $this->handler));
    }
}
