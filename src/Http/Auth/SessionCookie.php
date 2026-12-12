<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tkotosz\NoThrow\NoThrow;

/**
 * The cookie a session's id travels in: read from a request, set on the response to a sign-in,
 * cleared on the response to a sign-out. `HttpOnly` (no script reads it), `Secure` (HTTPS only;
 * browsers count `http://localhost` as secure), `SameSite=Lax` (not sent with another site's
 * form posts), `Path=/`.
 *
 *     $cookie = SessionCookie::named('session');
 *     $cookie->read($request);                   // the session's id, or null
 *     $cookie->set($response, $session);         // Set-Cookie: session=…; Expires=…; …
 *     $cookie->clear($response);                 // Set-Cookie: session=; Max-Age=0; …
 */
final readonly class SessionCookie
{
    #[NoThrow]
    private function __construct(public string $name, private bool $secure)
    {
    }

    /**
     * @param non-empty-string $name
     * @param bool $secure false only for plain HTTP on another host than localhost
     * @throws InvalidArgumentException a name a cookie cannot have
     */
    public static function named(string $name, bool $secure = true): self
    {
        if (preg_match('/^[A-Za-z0-9!#$%&\'*+\-.^_`|~]+$/', $name) !== 1) {
            throw new InvalidArgumentException("A cookie cannot be named \"$name\"");
        }

        return new self($name, $secure);
    }

    /** The session's id the request carries, or null. */
    public function read(ServerRequestInterface $request): ?string
    {
        return Credentials::cookie($request, $this->name);
    }

    /** The response, setting the cookie to the session's id until the session ends. */
    public function set(ResponseInterface $response, Session $session): ResponseInterface
    {
        $expires = gmdate('D, d M Y H:i:s', $session->expires) . ' GMT';

        return $response->withAddedHeader(
            'Set-Cookie',
            $this->name . '=' . rawurlencode($session->id) . "; Expires=$expires" . $this->attributes(),
        );
    }

    /** The response, clearing the cookie. */
    public function clear(ResponseInterface $response): ResponseInterface
    {
        return $response->withAddedHeader('Set-Cookie', $this->name . '=; Max-Age=0' . $this->attributes());
    }

    #[NoThrow]
    private function attributes(): string
    {
        return '; Path=/; HttpOnly' . ($this->secure ? '; Secure' : '') . '; SameSite=Lax';
    }
}
