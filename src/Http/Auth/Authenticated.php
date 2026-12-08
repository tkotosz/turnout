<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use Psr\Http\Message\ServerRequestInterface;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Http\Routing\Matched;

/**
 * A request whose user is known: what the application's authenticating step gives on. The
 * request, the route and its parameters (as `Matched` has them), and the user, of the
 * application's own type.
 *
 * @template-covariant TUser
 * @template-covariant TParams of array<string, string|int>
 */
final readonly class Authenticated
{
    /**
     * @param TUser $user
     * @param TParams $params
     */
    #[NoThrow]
    public function __construct(
        public mixed $user,
        public ServerRequestInterface $request,
        public string $route = '',
        public array $params = [],
    ) {
    }

    /**
     * The request a route took (or one taken without), now with its user.
     *
     * @template TTheUser
     * @template TTheParams of array<string, string|int>
     * @param TTheUser $user
     * @param Matched<TTheParams>|ServerRequestInterface $request
     * @return ($request is Matched<TTheParams> ? self<TTheUser, TTheParams> : self<TTheUser, array{}>)
     */
    #[NoThrow]
    public static function as(mixed $user, Matched|ServerRequestInterface $request): self
    {
        return $request instanceof Matched
            ? new self($user, $request->request, $request->route, $request->params)
            : new self($user, $request);
    }
}
