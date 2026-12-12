<?php

declare(strict_types=1);

namespace Turnout\Testing;

use Http\Discovery\Psr17Factory;
use JsonException;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Matched;

/**
 * Requests for tests, made with the PSR-7 implementation installed: a `GET`, a form posted, JSON
 * sent, and, on any request, a token, a cookie or a file uploaded added:
 *
 *     $kernel->handle(Requests::withToken(Requests::json('/users/import', ['rows' => $rows]), 't-ada'));
 *
 * They build; a test asserts with its own tools (see `Responses` for reading the answer).
 */
final class Requests
{
    private function __construct()
    {
    }

    public static function get(string $path): ServerRequestInterface
    {
        return self::to('GET', $path);
    }

    /** A request of any method, with no body. */
    public static function to(string $method, string $path): ServerRequestInterface
    {
        return new Psr17Factory()->createServerRequest($method, $path);
    }

    /** @param array<string, string|list<string>> $fields */
    public static function form(string $path, array $fields, string $method = 'POST'): ServerRequestInterface
    {
        return self::to($method, $path)
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withParsedBody($fields);
    }

    /** @throws JsonException when the data has no JSON form */
    public static function json(string $path, mixed $data, string $method = 'POST'): ServerRequestInterface
    {
        return self::to($method, $path)
            ->withHeader('Content-Type', 'application/json')
            ->withBody(
                new Psr17Factory()->createStream(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
            );
    }

    /** The request signed in with an API token (`Authorization: Bearer …`). */
    public static function withToken(ServerRequestInterface $request, string $token): ServerRequestInterface
    {
        return $request->withHeader('Authorization', "Bearer $token");
    }

    /** The request with a cookie (one more, beside those it has). */
    public static function withCookie(
        ServerRequestInterface $request,
        string $name,
        string $value,
    ): ServerRequestInterface {
        return $request
            ->withCookieParams([...$request->getCookieParams(), $name => $value])
            ->withAddedHeader('Cookie', "$name=" . rawurlencode($value));
    }

    /** The request as a multipart form with a file uploaded under a field's name. */
    public static function withUpload(
        ServerRequestInterface $request,
        string $field,
        string $contents,
        string $filename,
        string $type = 'application/octet-stream',
    ): ServerRequestInterface {
        $factory = new Psr17Factory();
        $file = $factory->createUploadedFile(
            $factory->createStream($contents),
            strlen($contents),
            UPLOAD_ERR_OK,
            $filename,
            $type,
        );

        return $request
            ->withHeader('Content-Type', 'multipart/form-data; boundary=turnout')
            ->withParsedBody(is_array($request->getParsedBody()) ? $request->getParsedBody() : [])
            ->withUploadedFiles([...$request->getUploadedFiles(), $field => $file]);
    }

    /**
     * The request as a route took it, for testing a step that takes `Matched` on its own.
     *
     * @template TParams of array<string, string|int>
     * @param TParams $params
     * @return Matched<TParams>
     */
    public static function matched(ServerRequestInterface $request, array $params = []): Matched
    {
        return new Matched($request, $request->getMethod() . ' ' . $request->getUri()->getPath(), $params);
    }
}
