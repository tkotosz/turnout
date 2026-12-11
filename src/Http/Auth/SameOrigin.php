<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use Psr\Http\Message\ServerRequestInterface;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Http\Routing\Matched;

/**
 * A step refusing a cross-site request that changes something: a form on another site posting to
 * this one with the browser's cookies (cross-site request forgery). It goes before the steps that
 * authenticate by a cookie.
 *
 * A request with a safe method (GET, HEAD, OPTIONS) passes; so does one whose browser says it is
 * of this site (`Sec-Fetch-Site: same-origin`, or `none`: typed in by the user), or, from an older
 * browser, whose `Origin` is this host. One with neither header is not a browser's and passes:
 * it carries no cookie of a browser's. Anything else is `NotAllowed` (403).
 */
final readonly class SameOrigin
{
    private const array SAFE = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * @template T of (
     *     Matched<array<string, string|int>>
     *     |Authenticated<mixed, array<string, string|int>>
     *     |ServerRequestInterface
     * )
     * @param T $request
     * @return T|NotAllowed
     */
    public function __invoke(
        Matched|Authenticated|ServerRequestInterface $request,
    ): Matched|Authenticated|ServerRequestInterface|NotAllowed {
        $psr = $request instanceof ServerRequestInterface ? $request : $request->request;

        return self::allows($psr) ? $request : new NotAllowed('A cross-site request may not change anything here.');
    }

    /** Whether the request is of this site, or safe, or not a browser's. */
    public static function allows(ServerRequestInterface $request): bool
    {
        if (in_array(strtoupper($request->getMethod()), self::SAFE, true)) {
            return true;
        }
        $site = strtolower(trim($request->getHeaderLine('Sec-Fetch-Site')));
        if ($site !== '') {
            return $site === 'same-origin' || $site === 'none';
        }
        $origin = trim($request->getHeaderLine('Origin'));
        if ($origin === '') {
            return true;
        }
        $parts = parse_url($origin);
        if ($parts === false || !isset($parts['host'])) {
            return false;
        }
        $host = strtolower($parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''));
        $own = strtolower(trim($request->getHeaderLine('Host')));
        if ($own === '') {
            $uri = $request->getUri();
            $own = strtolower($uri->getHost() . ($uri->getPort() !== null ? ':' . $uri->getPort() : ''));
        }

        return $host === $own;
    }

    /** its title, for people reading the flow */
    #[NoThrow]
    public function __toString(): string
    {
        return 'Same origin';
    }
}
