<?php

declare(strict_types=1);

namespace Turnout\Http\Input;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 400: a body that cannot be read (`UnreadableBody`). Answered with a problem saying why. */
final readonly class BadRequest
{
    public function __construct(private Respond $respond = new Respond())
    {
    }

    public function __invoke(UnreadableBody $e): ResponseInterface
    {
        return $this->respond->problem(400, 'Bad Request', $e->reason);
    }

    /** its title, for people reading the flow */
    public function __toString(): string
    {
        return 'Bad request';
    }
}
