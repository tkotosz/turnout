<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A conditional request answered: a `GET` or `HEAD` answered 200 with an `ETag` (`Respond::cached()`)
 * becomes 304 Not Modified, with no body, when the request's `If-None-Match` names that `ETag`: the
 * client has it already. The `Handler` does it for every response; one without an `ETag` is left
 * as it is. It is also a PSR-15 middleware, for a PSR-15 stack of another framework.
 */
final readonly class NotModified implements MiddlewareInterface
{
    /** The response, or 304 when the request's `If-None-Match` names its `ETag`. */
    public function answer(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if ($response->getStatusCode() !== 200 || !$this->has($request, $response->getHeaderLine('ETag'))) {
            return $response;
        }
        // a 304 has no body
        return $response->withStatus(304)
            ->withoutHeader('Content-Type')
            ->withoutHeader('Content-Length')
            ->withBody(new IterableStream([]));
    }

    /**
     * Whether the client has what this `ETag` stands for: a `GET` or `HEAD` whose `If-None-Match`
     * names it (or `*`), compared weakly, as RFC 9110 has it: `W/"x"` and `"x"` are the same.
     */
    public function has(ServerRequestInterface $request, string $etag): bool
    {
        $wanted = $request->getHeaderLine('If-None-Match');
        if ($etag === '' || $wanted === '' || !in_array(strtoupper($request->getMethod()), ['GET', 'HEAD'], true)) {
            return false;
        }
        $plain = static fn (string $tag): string => (string) preg_replace('#^W/#', '', trim($tag));
        $tags = array_map($plain, explode(',', $wanted));

        return in_array('*', $tags, true) || in_array($plain($etag), $tags, true);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $this->answer($request, $handler->handle($request));
    }
}
