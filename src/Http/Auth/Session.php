<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use Tkotosz\NoThrow\NoThrow;

/**
 * A user's session: its id (a secret: the cookie's value), the user's id, and when it ends (a Unix
 * time).
 */
final readonly class Session
{
    #[NoThrow]
    public function __construct(public string $id, public string $user, public int $expires)
    {
    }
}
