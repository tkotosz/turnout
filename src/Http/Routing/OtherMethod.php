<?php

declare(strict_types=1);

namespace Turnout\Http\Routing;

use Tkotosz\NoThrow\NoThrow;

/**
 * Why a route declined a request: its path matched, its method did not. Given in `NotAccepted`'s
 * `$because`; when no route takes the request, `NoSuchRoute` answers 405 with the methods the
 * path has (`Allow`).
 */
final readonly class OtherMethod
{
    /** @param string $allowed the route's method (`POST`) */
    #[NoThrow]
    public function __construct(public string $allowed)
    {
    }
}
