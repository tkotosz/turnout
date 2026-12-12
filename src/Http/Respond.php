<?php

declare(strict_types=1);

namespace Turnout\Http;

use Http\Discovery\Psr17Factory;
use InvalidArgumentException;
use JsonException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Responses for the steps and handlers that answer: `$respond->text(404, 'no such page')`,
 * `$respond->json(201, $user)`, and problem details (RFC 9457):
 * `$respond->problem(404, 'No such user', "There is no user named $name.")`. Made with the PSR-17
 * factories given, or those of the PSR-7 implementation installed (found by php-http/discovery).
 */
final readonly class Respond
{
    private ResponseFactoryInterface $responses;

    private StreamFactoryInterface $streams;

    public function __construct(?ResponseFactoryInterface $responses = null, ?StreamFactoryInterface $streams = null)
    {
        $installed = new Psr17Factory();
        $this->responses = $responses ?? $installed;
        $this->streams = $streams ?? $installed;
    }

    public function text(int $status, string $text): ResponseInterface
    {
        return $this->with($status, 'text/plain; charset=utf-8', $text);
    }

    public function html(int $status, string $html): ResponseInterface
    {
        return $this->with($status, 'text/html; charset=utf-8', $html);
    }

    /** @throws JsonException when the data has no JSON form */
    public function json(int $status, mixed $data): ResponseInterface
    {
        return $this->with(
            $status,
            'application/json',
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    /**
     * A problem, as RFC 9457 has it (`application/problem+json`): what kind (`type`, a URI; left
     * out for the default, `about:blank`, whose `title` is then the status's own phrase), a
     * `title` people read, the `status`, a `detail` about this occurrence, the `instance` it
     * happened to (a URI), and members of the application's own (`['errors' => […]]`).
     *
     * @param array<string, mixed> $extensions members of the application's own, after the standard ones
     * @throws InvalidArgumentException an extension member named like a standard one
     * @throws JsonException when an extension member has no JSON form
     */
    public function problem(
        int $status,
        string $title,
        ?string $detail = null,
        ?string $type = null,
        ?string $instance = null,
        array $extensions = [],
    ): ResponseInterface {
        $standard = array_filter(
            ['type' => $type, 'title' => $title, 'status' => $status, 'detail' => $detail, 'instance' => $instance],
            static fn (mixed $member): bool => $member !== null,
        );
        $clashing = array_intersect(array_keys($extensions), ['type', 'title', 'status', 'detail', 'instance']);
        if ($clashing !== []) {
            throw new InvalidArgumentException(
                'A problem\'s own members are given as its arguments, not as extensions: ' . implode(', ', $clashing),
            );
        }

        return $this->with(
            $status,
            'application/problem+json',
            json_encode($standard + $extensions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    /** A response with no body (204 No Content by default). */
    public function empty(int $status = 204): ResponseInterface
    {
        return $this->responses->createResponse($status);
    }

    /** Sends the client elsewhere (303 See Other by default: a GET of that address). */
    public function redirect(string $to, int $status = 303): ResponseInterface
    {
        return $this->responses->createResponse($status)->withHeader('Location', $to);
    }

    /**
     * Content to save (`Content-Disposition: attachment`): a file the client downloads under the
     * name given, written as RFC 6266 says (an ASCII name, and the whole name in UTF-8).
     */
    public function download(
        string|StreamInterface $content,
        string $filename,
        string $type = 'application/octet-stream',
    ): ResponseInterface {
        return $this->responses->createResponse(200)
            ->withHeader('Content-Type', $type)
            ->withHeader('Content-Disposition', self::disposition('attachment', $filename))
            ->withBody(is_string($content) ? $this->streams->createStream($content) : $content);
    }

    /**
     * A file, read as it is sent (never whole into memory): shown in the browser, or, with a
     * name, downloaded under it.
     *
     * @throws RuntimeException when the file cannot be read
     */
    public function file(string $path, string $type, ?string $filename = null): ResponseInterface
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("No file to send at $path");
        }
        $response = $this->responses->createResponse(200)
            ->withHeader('Content-Type', $type)
            ->withHeader('Content-Length', (string) filesize($path))
            ->withBody($this->streams->createStreamFromFile($path, 'r'));

        return $filename === null
            ? $response
            : $response->withHeader('Content-Disposition', self::disposition('attachment', $filename));
    }

    /**
     * A body written as it comes: each chunk of the iterable (a generator writing a CSV row at a
     * time) sent as it is made, so a large export takes no memory and starts at once. Its length is
     * not known in advance.
     *
     * @param iterable<string> $chunks
     */
    public function stream(int $status, iterable $chunks, string $type): ResponseInterface
    {
        return $this->responses->createResponse($status)
            ->withHeader('Content-Type', $type)
            ->withBody(new IterableStream($chunks));
    }

    /**
     * A response clients may keep: an `ETag` and `Cache-Control` (`private`, for one client, or
     * public; kept `$seconds`, or, with 0, asked about again every time). The `ETag` is made from
     * the version given (what `IfChanged` compares before the work), or else from the body. A
     * request sending the `ETag` back (`If-None-Match`) is answered 304, with no body, by the
     * `Handler`. A streamed body has no hash: with no version, it gets `Cache-Control` only.
     */
    public function cached(
        ResponseInterface $response,
        int $seconds = 0,
        bool $private = true,
        ?string $version = null,
    ): ResponseInterface {
        $control = ($private ? 'private' : 'public') . ($seconds > 0 ? ", max-age=$seconds" : ', no-cache');
        $response = $response->withHeader('Cache-Control', $control);
        if ($version !== null) {
            return $response->withHeader('ETag', self::etag($version));
        }
        $body = $response->getBody();
        if (!$body->isSeekable()) {
            return $response;
        }
        $body->rewind();
        $etag = self::etag($body->getContents());
        $body->rewind();

        return $response->withHeader('ETag', $etag);
    }

    /** The `ETag` of a body or a version: its hash, quoted. */
    public static function etag(string $of): string
    {
        return '"' . hash('xxh128', $of) . '"';
    }

    /** `attachment; filename="report.csv"; filename*=UTF-8''r%C3%A9sum%C3%A9.csv` */
    private static function disposition(string $kind, string $filename): string
    {
        $ascii = (string) preg_replace('/[^\x20-\x7e]|["\\\\]/u', '_', $filename);
        $header = sprintf('%s; filename="%s"', $kind, $ascii);

        return $ascii === $filename ? $header : $header . "; filename*=UTF-8''" . rawurlencode($filename);
    }

    private function with(int $status, string $type, string $body): ResponseInterface
    {
        return $this->responses->createResponse($status)
            ->withHeader('Content-Type', $type)
            ->withBody($this->streams->createStream($body));
    }
}
