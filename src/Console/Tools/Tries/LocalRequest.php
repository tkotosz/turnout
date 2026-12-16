<?php

declare(strict_types=1);

namespace Turnout\Console\Tools\Tries;

/**
 * Whether a request for a try comes from the viewer's own page: asked for at `127.0.0.1` or
 * `localhost` (not at another name pointing there: DNS rebinding), and, when the browser says
 * which page sent it (`Origin`), from the viewer's own address. A try runs the project's code:
 * a page of another site, open in the same browser, must not run one.
 */
final class LocalRequest
{
    private function __construct()
    {
    }

    /** @param array<array-key, mixed> $server the request's `$_SERVER` */
    public static function allowed(array $server): bool
    {
        $host = is_string($server['HTTP_HOST'] ?? null) ? $server['HTTP_HOST'] : '';
        if (preg_match('/^(?:127\.0\.0\.1|localhost|\[::1\])(?::\d+)?$/', $host) !== 1) {
            return false;
        }
        $origin = $server['HTTP_ORIGIN'] ?? null;

        return $origin === null || $origin === "http://$host";
    }
}
