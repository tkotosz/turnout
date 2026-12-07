<?php

declare(strict_types=1);

namespace Turnout\Http\Message;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Message\UriInterface;

/**
 * A PSR-7 request as a server received it: with the server's parameters, the cookies, the query's
 * parameters, the files uploaded, the parsed body, and attributes the application adds.
 */
final class ServerRequest extends Request implements ServerRequestInterface
{
    /** @var array<array-key, mixed> */
    private array $cookies = [];

    /** @var array<array-key, mixed> */
    private array $query = [];

    /** @var array<array-key, mixed> */
    private array $uploadedFiles = [];

    /** @var array<array-key, mixed>|object|null */
    private array|object|null $parsedBody = null;

    /** @var array<string, mixed> */
    private array $attributes = [];

    /**
     * @param array<string, string|list<string>> $headers
     * @param array<array-key, mixed> $serverParams
     */
    public function __construct(
        string $method,
        UriInterface|string $uri,
        array $headers = [],
        ?StreamInterface $body = null,
        string $protocol = '1.1',
        private readonly array $serverParams = [],
    ) {
        parent::__construct($method, $uri, $headers, $body, $protocol);
    }

    /** @return array<array-key, mixed> */
    public function getServerParams(): array
    {
        return $this->serverParams;
    }

    /** @return array<array-key, mixed> */
    public function getCookieParams(): array
    {
        return $this->cookies;
    }

    /** @param array<array-key, mixed> $cookies */
    public function withCookieParams(array $cookies): static
    {
        $request = clone $this;
        $request->cookies = $cookies;

        return $request;
    }

    /** @return array<array-key, mixed> */
    public function getQueryParams(): array
    {
        return $this->query;
    }

    /** @param array<array-key, mixed> $query */
    public function withQueryParams(array $query): static
    {
        $request = clone $this;
        $request->query = $query;

        return $request;
    }

    /** @return array<array-key, mixed> */
    public function getUploadedFiles(): array
    {
        return $this->uploadedFiles;
    }

    /** @param array<array-key, mixed> $uploadedFiles a tree of UploadedFileInterface */
    public function withUploadedFiles(array $uploadedFiles): static
    {
        self::checkUploadedFiles($uploadedFiles);
        $request = clone $this;
        $request->uploadedFiles = $uploadedFiles;

        return $request;
    }

    /** @return array<array-key, mixed>|object|null */
    public function getParsedBody(): array|object|null
    {
        return $this->parsedBody;
    }

    /** @param array<array-key, mixed>|object|null $data */
    public function withParsedBody($data): static
    {
        // @phpstan-ignore booleanAnd.alwaysFalse, notIdentical.alwaysFalse (the type is the interface's word; checked for callers that do not declare strict types)
        if (!is_array($data) && !is_object($data) && $data !== null) {
            throw new \InvalidArgumentException('A parsed body is an array, an object or null, ' . get_debug_type($data) . ' given');
        }
        $request = clone $this;
        $request->parsedBody = $data;

        return $request;
    }

    /** @return array<string, mixed> */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    public function getAttribute(string $name, $default = null): mixed
    {
        return array_key_exists($name, $this->attributes) ? $this->attributes[$name] : $default;
    }

    public function withAttribute(string $name, $value): static
    {
        $request = clone $this;
        $request->attributes[$name] = $value;

        return $request;
    }

    public function withoutAttribute(string $name): static
    {
        $request = clone $this;
        unset($request->attributes[$name]);

        return $request;
    }

    /** @param array<array-key, mixed> $files */
    private static function checkUploadedFiles(array $files): void
    {
        foreach ($files as $file) {
            if (is_array($file)) {
                self::checkUploadedFiles($file);
            } elseif (!$file instanceof UploadedFileInterface) {
                throw new \InvalidArgumentException('Uploaded files are UploadedFileInterface, in arrays as deep as the form named them');
            }
        }
    }
}
