<?php

declare(strict_types=1);

namespace Turnout\Http;

use Http\Discovery\Psr17Factory;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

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

    /** @throws \JsonException when the data has no JSON form */
    public function json(int $status, mixed $data): ResponseInterface
    {
        return $this->with($status, 'application/json', json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * A problem, as RFC 9457 has it (`application/problem+json`): what kind (`type`, a URI; left
     * out for the default, `about:blank`, whose `title` is then the status's own phrase), a
     * `title` people read, the `status`, a `detail` about this occurrence, the `instance` it
     * happened to (a URI), and members of the application's own (`['errors' => […]]`).
     *
     * @param array<string, mixed> $extensions members of the application's own, after the standard ones
     * @throws \InvalidArgumentException an extension member named like a standard one
     * @throws \JsonException when an extension member has no JSON form
     */
    public function problem(int $status, string $title, ?string $detail = null, ?string $type = null, ?string $instance = null, array $extensions = []): ResponseInterface
    {
        $standard = array_filter(
            ['type' => $type, 'title' => $title, 'status' => $status, 'detail' => $detail, 'instance' => $instance],
            static fn (mixed $member): bool => $member !== null,
        );
        $clashing = array_intersect(array_keys($extensions), ['type', 'title', 'status', 'detail', 'instance']);
        if ($clashing !== []) {
            throw new \InvalidArgumentException('A problem\'s own members are given as its arguments, not as extensions: ' . implode(', ', $clashing));
        }

        return $this->with($status, 'application/problem+json', json_encode($standard + $extensions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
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

    private function with(int $status, string $type, string $body): ResponseInterface
    {
        return $this->responses->createResponse($status)
            ->withHeader('Content-Type', $type)
            ->withBody($this->streams->createStream($body));
    }
}
