<?php

declare(strict_types=1);

namespace Turnout\Http\Message;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;

/** A PSR-7 request: a method, a URI (its host as the Host header), headers, a body. */
class Request extends Message implements RequestInterface
{
    /** a method: an RFC 7230 token, its case kept */
    private const string METHOD = '/^[a-zA-Z0-9\'`#$%&*+.^_|~!-]+$/D';

    private string $method;

    private UriInterface $uri;

    private ?string $requestTarget = null;

    /** @param array<string, string|list<string>> $headers */
    public function __construct(string $method, UriInterface|string $uri, array $headers = [], ?StreamInterface $body = null, string $protocol = '1.1')
    {
        $this->method = self::method($method);
        $this->uri = is_string($uri) ? new Uri($uri) : $uri;
        $this->setHeaders($headers);
        $this->setBody($body);
        $this->setProtocolVersion($protocol);
        if (!$this->hasHeader('Host')) {
            $this->hostFromUri();
        }
    }

    public function getRequestTarget(): string
    {
        if ($this->requestTarget !== null) {
            return $this->requestTarget;
        }
        $target = $this->uri->getPath();
        if ($target === '') {
            $target = '/';
        } elseif (str_starts_with($target, '//')) {
            $target = '/' . ltrim($target, '/');
        }
        $query = $this->uri->getQuery();

        return $query === '' ? $target : "$target?$query";
    }

    public function withRequestTarget(string $requestTarget): static
    {
        if ($requestTarget === '' || preg_match('/\s/', $requestTarget) === 1) {
            throw new \InvalidArgumentException('A request target is not empty and has no whitespace');
        }
        $request = clone $this;
        $request->requestTarget = $requestTarget;

        return $request;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function withMethod(string $method): static
    {
        $request = clone $this;
        $request->method = self::method($method);

        return $request;
    }

    public function getUri(): UriInterface
    {
        return $this->uri;
    }

    public function withUri(UriInterface $uri, bool $preserveHost = false): static
    {
        $request = clone $this;
        $request->uri = $uri;
        if (!$preserveHost || !$request->hasHeader('Host')) {
            $request->hostFromUri();
        }

        return $request;
    }

    /** The Host header from the URI's host (and port), first among the headers. */
    private function hostFromUri(): void
    {
        $host = $this->uri->getHost();
        if ($host === '') {
            return;
        }
        $port = $this->uri->getPort();
        $this->setHeader('Host', $port === null ? $host : "$host:$port", first: true);
    }

    private static function method(string $method): string
    {
        if (preg_match(self::METHOD, $method) !== 1) {
            throw new \InvalidArgumentException("A method is a token (GET, POST, PATCH, …), \"$method\" given");
        }

        return $method;
    }
}
