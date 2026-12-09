<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * A conditional request answered: a `GET` or `HEAD` answered 200 with an `ETag` (`Respond::cached()`)
 * becomes 304 Not Modified, with no body, when the request's `If-None-Match` names that `ETag`: the
 * client has it already. The `Handler` does it for every response; one without an `ETag` is left
 * as it is.
 */
final class NotModified
{
    private function __construct()
    {
    }

    public static function answer(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $etag = $response->getHeaderLine('ETag');
        if ($etag === '' || $response->getStatusCode() !== 200 || !in_array(strtoupper($request->getMethod()), ['GET', 'HEAD'], true)) {
            return $response;
        }
        $wanted = $request->getHeaderLine('If-None-Match');
        if ($wanted === '') {
            return $response;
        }
        // compared weakly, as RFC 9110 has it for If-None-Match: W/"x" and "x" are the same
        $plain = static fn (string $tag): string => (string) preg_replace('#^W/#', '', trim($tag));
        $tags = array_map($plain, explode(',', $wanted));
        if (!in_array('*', $tags, true) && !in_array($plain($etag), $tags, true)) {
            return $response;
        }
        // a 304 has no body
        return $response->withStatus(304)->withoutHeader('Content-Type')->withoutHeader('Content-Length')->withBody(new IterableStream([]));
    }
}
