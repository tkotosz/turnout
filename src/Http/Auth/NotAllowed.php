<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/**
 * A request its user may not make: what an application's authorizing step gives (an order of
 * someone else's), and what `SameOrigin` gives for a cross-site one. Answered with 403
 * (`Forbidden`).
 */
final readonly class NotAllowed implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason = 'This is not allowed.')
    {
    }
}
