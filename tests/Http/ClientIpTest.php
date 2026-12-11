<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\ClientIp;

/** The client's address, believing X-Forwarded-For only from a trusted proxy. */
final class ClientIpTest extends TestCase
{
    public function testWithNoProxyTheConnectionsAddress(): void
    {
        self::assertSame(
            '203.0.113.7',
            new ClientIp()->of(self::request('203.0.113.7', '198.51.100.1')),
            'the header not believed',
        );
        self::assertSame('', new ClientIp()->of(new Psr17Factory()->createServerRequest('GET', '/')), 'no address');
    }

    public function testBehindATrustedProxyTheClientItNames(): void
    {
        $ip = new ClientIp(['10.0.0.0/8']);

        self::assertSame('198.51.100.1', $ip->of(self::request('10.1.2.3', '198.51.100.1')));
        // a client naming itself someone else: its own address is the last the proxy did not add
        self::assertSame('198.51.100.1', $ip->of(self::request('10.1.2.3', '1.2.3.4, 198.51.100.1')));
        // through two trusted proxies
        self::assertSame('198.51.100.1', $ip->of(self::request('10.1.2.3', '198.51.100.1, 10.9.9.9')));
        // nothing named: the proxy itself
        self::assertSame('10.1.2.3', $ip->of(self::request('10.1.2.3', '')));
        // a proxy not trusted: its header not believed
        self::assertSame('192.0.2.1', $ip->of(self::request('192.0.2.1', '198.51.100.1')));
    }

    public function testRangesAndSingleAddressesInIPv4AndIPv6(): void
    {
        $ip = new ClientIp(['192.168.0.0/23', '::1', '2001:db8::/32']);

        self::assertSame('198.51.100.1', $ip->of(self::request('192.168.1.200', '198.51.100.1')), 'in a /23');
        self::assertSame('192.168.2.1', $ip->of(self::request('192.168.2.1', '198.51.100.1')), 'just outside it');
        self::assertSame('2001:db9::1', $ip->of(self::request('::1', '2001:db9::1')));
        self::assertSame('2001:db9::1', $ip->of(self::request('2001:db8:abcd::5', '2001:db9::1')));
        self::assertSame('::1', $ip->of(self::request('::1', 'not an address')), 'a hop that is no address: the proxy');
    }

    private static function request(string $remote, string $forwarded): ServerRequestInterface
    {
        $request = new Psr17Factory()->createServerRequest('GET', '/', ['REMOTE_ADDR' => $remote]);

        return $forwarded === '' ? $request : $request->withHeader('X-Forwarded-For', $forwarded);
    }
}
