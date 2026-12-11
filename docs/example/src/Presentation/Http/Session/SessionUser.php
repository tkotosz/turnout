<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Session;

use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Auth\SessionCookie;
use Turnout\Http\Auth\Sessions;
use Turnout\Http\Auth\Unauthenticated;
use Turnout\Http\Routing\Matched;

/** The application's step: the user a session cookie is of. */
final readonly class SessionUser
{
    public function __construct(private Sessions $sessions, private SessionCookie $cookie)
    {
    }

    /**
     * @param Matched<array{}> $matched
     * @return Authenticated<string, array{}>|Unauthenticated
     */
    public function __invoke(Matched $matched): Authenticated|Unauthenticated
    {
        $id = $this->cookie->read($matched->request);
        $session = $id === null ? null : $this->sessions->find($id);

        return $session === null
            ? new Unauthenticated('Sign in first.', challenge: '')
            : Authenticated::as($session->user, $matched);
    }
}
