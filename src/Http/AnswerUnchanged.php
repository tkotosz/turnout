<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * 304: the client has this version (`Unchanged`, from `IfChanged`). No body; the `ETag` and the
 * `Cache-Control` the full answer has, so give it the same `$seconds` and `$private` as the full
 * answer's `Respond::cached()`.
 */
final readonly class AnswerUnchanged
{
    public function __construct(
        private Respond $respond = new Respond(),
        private int $seconds = 0,
        private bool $private = true,
    ) {
    }

    public function __invoke(Unchanged $unchanged): ResponseInterface
    {
        return $this->respond->cached($this->respond->empty(304), $this->seconds, $this->private)
            ->withHeader('ETag', $unchanged->etag);
    }

    /** its title, for people reading the flow */
    public function __toString(): string
    {
        return 'Not modified';
    }
}
