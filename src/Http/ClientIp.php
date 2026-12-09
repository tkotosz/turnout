<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The address of the client that made a request. Behind a proxy (a load balancer, a CDN) the
 * connection comes from the proxy, which names the client in `X-Forwarded-For`; that header is
 * believed only when the connection comes from a proxy the application trusts, so a client cannot
 * name itself someone else. A step needing the address takes this in its constructor:
 *
 *     ClientIp::class => static fn (): ClientIp => new ClientIp(['10.0.0.0/8', '2001:db8::/32']),
 */
final readonly class ClientIp
{
    /** @param list<string> $trusted the proxies trusted: addresses and ranges (`10.0.0.0/8`, `::1`) */
    public function __construct(private array $trusted = [])
    {
    }

    /**
     * The client's address: the connection's (`REMOTE_ADDR`), or, when that is a trusted proxy,
     * the last address of `X-Forwarded-For` that is not one (read from the right: a proxy appends
     * the address it was reached from). Empty when the request has no address (a test's request).
     */
    public function of(ServerRequestInterface $request): string
    {
        $remote = $request->getServerParams()['REMOTE_ADDR'] ?? '';
        $address = is_string($remote) ? $remote : '';
        if (!$this->isTrusted($address)) {
            return $address;
        }
        $forwarded = array_map(trim(...), explode(',', $request->getHeaderLine('X-Forwarded-For')));
        foreach (array_reverse($forwarded) as $hop) {
            if (filter_var($hop, FILTER_VALIDATE_IP) === false) {
                // a hop that is no address: nothing before it can be believed
                return $address;
            }
            if (!$this->isTrusted($hop)) {
                return $hop;
            }
            $address = $hop;
        }

        return $address;
    }

    private function isTrusted(string $address): bool
    {
        foreach ($this->trusted as $proxy) {
            if (self::within($address, $proxy)) {
                return true;
            }
        }

        return false;
    }

    /** Whether an address is the one given, or in the range given (`10.0.0.0/8`). */
    private static function within(string $address, string $range): bool
    {
        $slash = strpos($range, '/');
        $network = $slash === false ? $range : substr($range, 0, $slash);
        if (filter_var($address, FILTER_VALIDATE_IP) === false || filter_var($network, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $ip = (string) inet_pton($address);
        $net = (string) inet_pton($network);
        if (strlen($ip) !== strlen($net)) {
            return false;
        }
        $bits = $slash === false ? null : (int) substr($range, $slash + 1);
        $bits = $bits === null ? strlen($ip) * 8 : (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($ip, 0, $bytes) !== substr($net, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($ip[$bytes]) & $mask) === (ord($net[$bytes]) & $mask);
    }
}
