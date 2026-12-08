<?php

declare(strict_types=1);

namespace Turnout\Http\Routing;

use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipeline\NoThrow;

/**
 * A request a route took: the request as it came, the route (its method and pattern: what a label
 * may show, with no value from the path in it), and the parameters read from its path, typed as
 * the pattern says (`{id:int}`: an int).
 *
 * @template-covariant TParams of array<string, string|int>
 */
final readonly class Matched
{
    /** @param TParams $params */
    #[NoThrow]
    public function __construct(
        public ServerRequestInterface $request,
        public string $route,
        public array $params,
    ) {
    }
}
