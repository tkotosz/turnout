<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Writes its name into the `x-seen` header of the response, after the ones further in. */
final readonly class Tag implements MiddlewareInterface
{
    public function __construct(private string $name)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request->withAddedHeader('x-passed', $this->name));
        $passed = $request->getHeaderLine('x-passed');

        return $response
            ->withAddedHeader('x-seen', $this->name)
            ->withHeader('x-passed-' . $this->name, $passed === '' ? '-' : $passed);
    }
}
