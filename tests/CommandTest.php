<?php

declare(strict_types=1);

namespace Turnout\Tests;

use PHPUnit\Framework\TestCase;

/** `turnout export` and `turnout view`, run as an application runs them. */
final class CommandTest extends TestCase
{
    private const string PIPELINES = __DIR__ . '/Fixtures/pipelines.php';

    public function testExportPrintsEachPipelinesDocumentByName(): void
    {
        $output = (string) shell_exec(sprintf('%s %s export --pipelines %s', escapeshellarg(PHP_BINARY), escapeshellarg(self::bin()), escapeshellarg(self::PIPELINES)));
        $exported = json_decode($output, true);

        self::assertIsArray($exported);
        self::assertSame(['Check'], array_keys($exported));
        self::assertIsArray($exported['Check']);
        self::assertSame(['turnout.pipeline/1', 'Check'], [$exported['Check']['format'] ?? null, $exported['Check']['name'] ?? null]);
        $document = json_decode($output, false, flags: JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $document);
        Documents::assertValidJson(json_encode($document->Check, JSON_THROW_ON_ERROR));
    }

    public function testViewServesTheViewerAndThePipelines(): void
    {
        $port = self::freePort();
        $server = proc_open([PHP_BINARY, self::bin(), 'view', '--port', (string) $port, '--pipelines', self::PIPELINES], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
        self::assertIsResource($server);
        try {
            $names = self::get($port, '/api/pipelines');
            $pipeline = json_decode(self::get($port, '/api/pipeline?name=Check'), true);
            $page = self::get($port, '/Check');
        } finally {
            // the command runs PHP's built-in server as a child: stop both
            $status = proc_get_status($server);
            exec('pkill -P ' . $status['pid']);
            proc_terminate($server);
            proc_close($server);
        }

        self::assertSame('["Check"]', $names);
        self::assertIsArray($pipeline);
        self::assertSame('turnout.pipeline/1', $pipeline['format'] ?? null);
        self::assertStringContainsString('<div id="root">', $page, 'the viewer, for any address');
    }

    private static function bin(): string
    {
        return dirname(__DIR__) . '/bin/turnout';
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    /** What the server answers, once it is up. */
    private static function get(int $port, string $path): string
    {
        for ($tries = 0; $tries < 50; $tries++) {
            $body = @file_get_contents("http://127.0.0.1:$port$path");
            if ($body !== false) {
                return $body;
            }
            usleep(100_000);
        }
        self::fail("nothing answered on port $port");
    }
}
