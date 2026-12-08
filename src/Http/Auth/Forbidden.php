<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 403: a request its user may not make (`NotAllowed`). Answered with a problem saying why. */
final readonly class Forbidden
{
    public function __construct(private Respond $respond = new Respond())
    {
    }

    public function __invoke(NotAllowed $e): ResponseInterface
    {
        return $this->respond->problem(403, 'Forbidden', $e->reason);
    }

    /** its title, for people reading the flow */
    public function __toString(): string
    {
        return 'Forbidden';
    }
}
