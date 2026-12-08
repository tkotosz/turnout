<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Where a request carries what it is authenticated by: a bearer token, a header of the
 * application's (an API key), a cookie (a session's id). Each gives the credential, or null when
 * there is none (or an empty one); the application's authenticating step checks it.
 */
final readonly class Credentials
{
    /** `Authorization: Bearer <token>` (RFC 6750): the token. */
    public static function bearer(ServerRequestInterface $request): ?string
    {
        $given = trim($request->getHeaderLine('Authorization'));
        if (preg_match('/^Bearer +([A-Za-z0-9\-._~+\/]+=*)$/i', $given, $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    /** A header of the application's (`X-Api-Key`): its value; a header given twice is none. */
    public static function header(ServerRequestInterface $request, string $name): ?string
    {
        $values = $request->getHeader($name);
        if (count($values) !== 1) {
            return null;
        }
        $value = trim($values[0]);

        return $value === '' ? null : $value;
    }

    /** A cookie: its value, from what the server parsed, or the `Cookie` header. */
    public static function cookie(ServerRequestInterface $request, string $name): ?string
    {
        $cookies = $request->getCookieParams();
        if (!array_key_exists($name, $cookies)) {
            foreach (explode(';', $request->getHeaderLine('Cookie')) as $pair) {
                $parts = explode('=', trim($pair), 2);
                if (count($parts) === 2 && $parts[0] === $name) {
                    $cookies[$name] = urldecode($parts[1]);
                    break;
                }
            }
        }
        $value = $cookies[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
