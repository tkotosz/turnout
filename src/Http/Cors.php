<?php

declare(strict_types=1);

namespace Turnout\Http;

use Http\Discovery\Psr17Factory;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Cross-origin requests a browser may make to the application (CORS): from which origins, with
 * which methods and headers. A preflight (`OPTIONS` with `Origin` and
 * `Access-Control-Request-Method`) is answered 204 without running the application; every other
 * response to an allowed origin gets `Access-Control-Allow-Origin`. A request from an origin not
 * allowed gets no CORS header, so the browser keeps the response from the page.
 *
 * It is about every response (a 404 too), not one route's flow: the `Handler` applies it around
 * the application, when the services define it:
 *
 *     Cors::class => static fn (): Cors => new Cors(['https://app.example.com'], credentials: true),
 *
 * It is a PSR-15 middleware too, for any PSR-15 stack.
 */
final readonly class Cors implements MiddlewareInterface
{
    private ResponseFactoryInterface $responses;

    /**
     * @param list<string>|'*' $origins the origins allowed (`https://app.example.com`), or any
     * @param list<string> $methods the methods a preflight allows
     * @param list<string> $headers the request headers a preflight allows
     * @param list<string> $exposed the response headers a page may read, beyond the simple ones
     * @param bool $credentials whether a page may send cookies and read the response to them
     *                          (the origin is then named, never `*`)
     * @param int $maxAge how long, in seconds, a browser may keep a preflight's answer
     */
    public function __construct(
        private array|string $origins,
        private array $methods = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'],
        private array $headers = ['Content-Type', 'Authorization'],
        private array $exposed = [],
        private bool $credentials = false,
        private int $maxAge = 600,
        ?ResponseFactoryInterface $responses = null,
    ) {
        $this->responses = $responses ?? new Psr17Factory();
    }

    /** The answer to a preflight, or null for any other request (the application answers it). */
    public function preflight(ServerRequestInterface $request): ?ResponseInterface
    {
        if (
            strtoupper($request->getMethod()) !== 'OPTIONS'
            || !$request->hasHeader('Origin')
            || !$request->hasHeader('Access-Control-Request-Method')
        ) {
            return null;
        }
        $response = $this->responses->createResponse(204)->withHeader('Vary', 'Origin');
        $origin = $this->allowed($request->getHeaderLine('Origin'));
        if ($origin === null) {
            return $response;
        }

        return $this->credentialed($response->withHeader('Access-Control-Allow-Origin', $origin))
            ->withHeader('Access-Control-Allow-Methods', implode(', ', $this->methods))
            ->withHeader('Access-Control-Allow-Headers', implode(', ', $this->headers))
            ->withHeader('Access-Control-Max-Age', (string) $this->maxAge);
    }

    /** The application's response, with the CORS headers for the request's origin when it is allowed. */
    public function answer(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if (!$request->hasHeader('Origin')) {
            return $response;
        }
        $response = $response->withAddedHeader('Vary', 'Origin');
        $origin = $this->allowed($request->getHeaderLine('Origin'));
        if ($origin === null) {
            return $response;
        }
        $response = $this->credentialed($response->withHeader('Access-Control-Allow-Origin', $origin));

        return $this->exposed === []
            ? $response
            : $response->withHeader('Access-Control-Expose-Headers', implode(', ', $this->exposed));
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $this->preflight($request) ?? $this->answer($request, $handler->handle($request));
    }

    /** What `Access-Control-Allow-Origin` says for an origin: `*`, the origin itself, or null (not allowed). */
    private function allowed(string $origin): ?string
    {
        if ($this->origins === '*') {
            return $this->credentials ? $origin : '*';
        }

        return in_array($origin, $this->origins, true) ? $origin : null;
    }

    private function credentialed(ResponseInterface $response): ResponseInterface
    {
        return $this->credentials ? $response->withHeader('Access-Control-Allow-Credentials', 'true') : $response;
    }
}
