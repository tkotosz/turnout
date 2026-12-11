<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Session;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Auth\SessionCookie;
use Turnout\Http\Auth\Sessions;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;

/** 204: signed in as ada, the session's cookie set. A real one checks a password first (password_verify). */
final readonly class StartSession
{
    public function __construct(private Sessions $sessions, private SessionCookie $cookie, private Respond $respond)
    {
    }

    /** @param Matched<array{}> $in */
    public function __invoke(Matched $in): ResponseInterface
    {
        return $this->cookie->set($this->respond->empty(204), $this->sessions->start('ada'));
    }
}
