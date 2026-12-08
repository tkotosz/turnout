<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/**
 * A request with no user: no credential, or one that is not valid. Answered with 401
 * (`Unauthorized`), its challenge in `WWW-Authenticate`: how to authenticate (`Bearer`, the
 * default; `Bearer realm="api"`; none, for a session cookie: an empty string).
 */
final readonly class Unauthenticated implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason = 'Authenticate first.', public string $challenge = 'Bearer')
    {
    }
}
