<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Session;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Auth\SessionCookie;
use Turnout\Http\Auth\Sessions;
use Turnout\Http\Respond;

/** 204: the session ended, its cookie cleared. */
final readonly class EndSession
{
    public function __construct(private Sessions $sessions, private SessionCookie $cookie, private Respond $respond)
    {
    }

    /** @param Authenticated<string, array{}> $me */
    public function __invoke(Authenticated $me): ResponseInterface
    {
        $this->sessions->end((string) $this->cookie->read($me->request));

        return $this->cookie->clear($this->respond->empty(204));
    }
}
