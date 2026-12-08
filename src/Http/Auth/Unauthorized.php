<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 401: a request with no user (`Unauthenticated`). A problem, with `WWW-Authenticate` saying how. */
final readonly class Unauthorized
{
    public function __construct(private Respond $respond = new Respond())
    {
    }

    public function __invoke(Unauthenticated $e): ResponseInterface
    {
        $response = $this->respond->problem(401, 'Unauthorized', $e->reason);

        return $e->challenge === '' ? $response : $response->withHeader('WWW-Authenticate', $e->challenge);
    }

    /** its title, for people reading the flow */
    public function __toString(): string
    {
        return 'Unauthorized';
    }
}
