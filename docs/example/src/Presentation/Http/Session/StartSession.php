<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Session;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Auth\SessionCookie;
use Turnout\Http\Auth\Sessions;
use Turnout\Http\Respond;

/** 204: a session started for the user signed in, its cookie set. */
final readonly class StartSession
{
    public function __construct(private Sessions $sessions, private SessionCookie $cookie, private Respond $respond)
    {
    }

    public function __invoke(string $user): ResponseInterface
    {
        return $this->cookie->set($this->respond->empty(204), $this->sessions->start($user));
    }
}
