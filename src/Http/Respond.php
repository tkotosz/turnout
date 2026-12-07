<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Responses for the steps and handlers that answer, made with the PSR-17 factories the
 * application uses: `$respond->text(404, 'no such page')`, `$respond->json(201, $user)`.
 */
final readonly class Respond
{
    public function __construct(
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
    ) {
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
