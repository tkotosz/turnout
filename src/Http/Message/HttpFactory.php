<?php

declare(strict_types=1);

namespace Turnout\Http\Message;

use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;

/**
 * Every PSR-17 factory in one: requests, responses, server requests, streams, uploaded files,
 * URIs. And the server request PHP received, from its globals (`fromGlobals()`), for a front
 * controller.
 */
final class HttpFactory implements RequestFactoryInterface, ResponseFactoryInterface, ServerRequestFactoryInterface, StreamFactoryInterface, UploadedFileFactoryInterface, UriFactoryInterface
{
    public function createRequest(string $method, $uri): RequestInterface
    {
        return new Request($method, self::uri($uri));
    }

    public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
    {
        return new Response($code, reasonPhrase: $reasonPhrase);
    }

    /** @param array<array-key, mixed> $serverParams */
    public function createServerRequest(string $method, $uri, array $serverParams = []): ServerRequestInterface
    {
        return new ServerRequest($method, self::uri($uri), serverParams: $serverParams);
    }

    public function createStream(string $content = ''): StreamInterface
    {
        return Stream::of($content);
    }

    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        if ($mode === '' || strpbrk($mode[0], 'rwaxc') === false) {
            throw new \InvalidArgumentException("A mode to open a file with starts with r, w, a, x or c, \"$mode\" given");
        }
        $resource = @fopen($filename, $mode);
        if ($resource === false) {
            throw new \RuntimeException("The file $filename could not be opened");
        }

        return new Stream($resource);
    }

    public function createStreamFromResource($resource): StreamInterface
    {
        return new Stream($resource);
    }

    public function createUploadedFile(StreamInterface $stream, ?int $size = null, int $error = \UPLOAD_ERR_OK, ?string $clientFilename = null, ?string $clientMediaType = null): UploadedFileInterface
    {
        return new UploadedFile($stream, $size ?? $stream->getSize(), $error, $clientFilename, $clientMediaType);
    }

    public function createUri(string $uri = ''): UriInterface
    {
        return new Uri($uri);
    }

    /**
     * The request PHP received: its method, URI, headers and protocol from `$_SERVER`, the cookies,
     * the query's parameters, the files uploaded, the form posted (`$_POST`, for a form's content
     * type), and the body to read (`php://input`).
     *
     * @param array<array-key, mixed>|null $server `$_SERVER` when not given; the others likewise
     * @param array<array-key, mixed>|null $query
     * @param array<array-key, mixed>|null $post
     * @param array<array-key, mixed>|null $cookies
     * @param array<array-key, mixed>|null $files
     */
    public static function fromGlobals(?array $server = null, ?array $query = null, ?array $post = null, ?array $cookies = null, ?array $files = null): ServerRequestInterface
    {
        $server ??= $_SERVER;
        $headers = [];
        foreach ($server as $key => $value) {
            if (!is_string($value) || !is_string($key)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $headers[self::headerName(substr($key, 5))] = $value;
            } elseif ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
                $headers[self::headerName($key)] = $value;
            }
        }
        $method = is_string($server['REQUEST_METHOD'] ?? null) ? $server['REQUEST_METHOD'] : 'GET';
        $protocol = is_string($server['SERVER_PROTOCOL'] ?? null) ? str_replace('HTTP/', '', $server['SERVER_PROTOCOL']) : '1.1';
        $input = fopen('php://input', 'r');
        $request = new ServerRequest($method, self::uriOf($server), $headers, $input === false ? null : new Stream($input), $protocol, $server);
        $type = strtolower(explode(';', $request->getHeaderLine('Content-Type'))[0]);
        $form = $method === 'POST' && in_array(trim($type), ['application/x-www-form-urlencoded', 'multipart/form-data'], true);

        return $request
            ->withCookieParams($cookies ?? $_COOKIE)
            ->withQueryParams($query ?? $_GET)
            ->withUploadedFiles(self::uploaded($files ?? $_FILES))
            ->withParsedBody($form ? ($post ?? $_POST) : null);
    }

    private static function uri(mixed $uri): UriInterface
    {
        if ($uri instanceof UriInterface) {
            return $uri;
        }
        if (!is_string($uri)) {
            throw new \InvalidArgumentException('A URI is a string or a UriInterface, ' . get_debug_type($uri) . ' given');
        }

        return new Uri($uri);
    }

    /** `CONTENT_TYPE` → `Content-Type`, `ACCEPT_LANGUAGE` → `Accept-Language`. */
    private static function headerName(string $key): string
    {
        return str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', $key))));
    }

    /** @param array<array-key, mixed> $server */
    private static function uriOf(array $server): UriInterface
    {
        $https = $server['HTTPS'] ?? null;
        $scheme = is_string($https) && $https !== '' && strtolower($https) !== 'off' ? 'https' : 'http';
        $hostHeader = is_string($server['HTTP_HOST'] ?? null) ? $server['HTTP_HOST'] : (is_string($server['SERVER_NAME'] ?? null) ? $server['SERVER_NAME'] : '');
        $uri = new Uri()->withScheme($scheme);
        if ($hostHeader !== '') {
            $parts = parse_url("$scheme://$hostHeader");
            $uri = $uri->withHost($parts['host'] ?? '');
            $port = $parts['port'] ?? (is_numeric($server['SERVER_PORT'] ?? null) && !isset($server['HTTP_HOST']) ? (int) $server['SERVER_PORT'] : null);
            if ($port !== null) {
                $uri = $uri->withPort($port);
            }
        }
        $target = is_string($server['REQUEST_URI'] ?? null) ? $server['REQUEST_URI'] : '/';
        $path = parse_url($target, PHP_URL_PATH);
        $query = is_string($server['QUERY_STRING'] ?? null) ? $server['QUERY_STRING'] : (string) parse_url($target, PHP_URL_QUERY);

        return $uri->withPath(is_string($path) ? $path : '/')->withQuery($query);
    }

    /**
     * `$_FILES` as PSR-7 uploaded files, in arrays as deep as the form named them (`photos[]`:
     * PHP's per-field arrays turned per file).
     *
     * @param array<array-key, mixed> $files
     * @return array<array-key, mixed>
     */
    private static function uploaded(array $files): array
    {
        $uploaded = [];
        foreach ($files as $name => $file) {
            if (!is_array($file)) {
                continue;
            }
            $uploaded[$name] = isset($file['tmp_name']) ? self::fileOf($file['tmp_name'], $file['size'] ?? null, $file['error'] ?? \UPLOAD_ERR_OK, $file['name'] ?? null, $file['type'] ?? null) : self::uploaded($file);
        }

        return $uploaded;
    }

    /** @return UploadedFileInterface|array<array-key, mixed> one file, or (a field of several) a tree of them */
    private static function fileOf(mixed $tmp, mixed $size, mixed $error, mixed $name, mixed $type): UploadedFileInterface|array
    {
        if (is_array($tmp)) {
            $files = [];
            foreach ($tmp as $key => $one) {
                $files[$key] = self::fileOf($one, is_array($size) ? ($size[$key] ?? null) : null, is_array($error) ? ($error[$key] ?? \UPLOAD_ERR_OK) : \UPLOAD_ERR_OK, is_array($name) ? ($name[$key] ?? null) : null, is_array($type) ? ($type[$key] ?? null) : null);
            }

            return $files;
        }

        return new UploadedFile(is_string($tmp) ? $tmp : '', is_numeric($size) ? (int) $size : null, is_int($error) ? $error : \UPLOAD_ERR_OK, is_string($name) ? $name : null, is_string($type) ? $type : null);
    }
}
