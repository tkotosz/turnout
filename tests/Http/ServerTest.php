<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Turnout\Http\Respond;
use Turnout\Trace\Traces;

/** A front controller in one call, run by a real server; and responses made with the implementation installed. */
final class ServerTest extends TestCase
{
    public function testTheRequestPhpReceivedIsAnsweredAndTheResponseSent(): void
    {
        $traces = sys_get_temp_dir() . '/turnout-serve-' . bin2hex(random_bytes(4));
        $port = self::freePort();
        $server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:$port", dirname(__DIR__) . '/Fixtures/serve.php'],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['TURNOUT_TRACES' => $traces] + getenv(),
        );
        self::assertIsResource($server);
        try {
            $hello = self::fetch("http://127.0.0.1:$port/hello/ada");
            $echo = self::fetch("http://127.0.0.1:$port/echo?page=2", [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\nX-Test: yes",
                'content' => 'name=ada',
            ]);
            $missing = self::fetch("http://127.0.0.1:$port/nowhere");
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
        $labels = array_column(new Traces($traces)->runs('Served'), 'label');
        array_map(unlink(...), glob("$traces/*/*.json") ?: []);
        array_map(rmdir(...), glob("$traces/*", GLOB_ONLYDIR) ?: []);
        rmdir($traces);

        self::assertSame([200, 'Hello, ada!'], $hello);
        self::assertSame([200, '{"query":{"page":"2"},"form":{"name":"ada"},"header":"yes","body":"name=ada"}'], $echo);
        self::assertSame([404, '{"title":"Not Found","status":404}'], $missing);
        self::assertSame(
            ['GET (no route)', 'POST /echo', 'GET /hello/{name}'],
            $labels,
            'each run kept, labeled with its route',
        );
    }

    public function testRespondMakesItsResponsesWithTheImplementationInstalled(): void
    {
        $response = new Respond()->json(201, ['name' => 'ada']);

        self::assertInstanceOf(Response::class, $response, 'nyholm/psr7, the one installed for the tests');
        self::assertSame(
            [201, 'application/json', '{"name":"ada"}'],
            [$response->getStatusCode(), $response->getHeaderLine('Content-Type'), (string) $response->getBody()],
        );
    }

    /**
     * Its status and body, once the server answers.
     *
     * @param array<string, string> $http
     * @return array{int, string}
     */
    private static function fetch(string $url, array $http = []): array
    {
        for ($tries = 0; $tries < 50; $tries++) {
            $body = @file_get_contents(
                $url,
                false,
                stream_context_create(['http' => ['ignore_errors' => true] + $http]),
            );
            if ($body !== false) {
                preg_match('/^HTTP\/\S+ (\d+)/', http_get_last_response_headers()[0] ?? '', $status);

                return [(int) ($status[1] ?? 0), $body];
            }
            usleep(100_000);
        }
        self::fail("nothing answered at $url");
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
