<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Session;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Respond;

/** 200: who is signed in. */
final readonly class SayWho
{
    public function __construct(private Respond $respond)
    {
    }

    /** @param Authenticated<string, array{}> $me */
    public function __invoke(Authenticated $me): ResponseInterface
    {
        return $this->respond->text(200, "You are {$me->user}.");
    }
}
