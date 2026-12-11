<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use PHPUnit\Framework\TestCase;

/** A response sent by PHP, as a front controller sends it: read back from a real server. */
final class EmitterTest extends TestCase
{
    public function testTheStatusTheHeadersAndTheBodyAreSent(): void
    {
        $port = self::freePort();
        $server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:$port", dirname(__DIR__) . '/Fixtures/emit.php'],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($server);
        try {
            $body = false;
            for ($tries = 0; $tries < 50 && $body === false; $tries++) {
                usleep(100_000);
                $body = @file_get_contents(
                    "http://127.0.0.1:$port/",
                    false,
                    stream_context_create(['http' => ['ignore_errors' => true]]),
                );
            }
            // the response's status line and headers, as PHP's HTTP wrapper read them
            $headers = http_get_last_response_headers() ?? [];
        } finally {
            proc_terminate($server);
            proc_close($server);
        }

        self::assertSame(str_repeat('x', 20000), $body);
        self::assertStringContainsString(' 201 ', $headers[0] ?? '');
        self::assertContains('Content-Type: text/plain; charset=utf-8', $headers);
        self::assertSame(
            ['Set-Cookie: a=1', 'Set-Cookie: b=2'],
            array_values(array_filter($headers, static fn (string $h): bool => str_starts_with($h, 'Set-Cookie'))),
        );
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }
}
