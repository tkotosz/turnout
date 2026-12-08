<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;
use Turnout\Pipeline\NoneAccepted;

/** 404: no route takes the request (`choose` gave `NoneAccepted`). Answered with a problem. */
final readonly class NoSuchRoute
{
    public function __construct(private Respond $respond = new Respond())
    {
    }

    public function __invoke(NoneAccepted $e): ResponseInterface
    {
        return $this->respond->problem(404, 'Not Found');
    }

    /** its title, for people reading the flow */
    public function __toString(): string
    {
        return 'No such route';
    }
}
