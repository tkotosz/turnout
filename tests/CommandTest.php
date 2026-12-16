<?php

declare(strict_types=1);

namespace Turnout\Tests;

use Closure;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use stdClass;
use Turnout\Kernel;
use Turnout\Tests\Console\Scratchpad\ScratchedProject;
use Turnout\Tests\Console\Tries\TriedProject;
use Turnout\Tests\Fixtures\Shell\App\CountVisit;
use Turnout\Tests\Fixtures\Shell\App\Visit;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

/**
 * `turnout serve`, `turnout export`, `turnout view` and `turnout plan`, run as an application runs them: in a
 * project's folder, or on a file listing pipelines.
 */
final class CommandTest extends TestCase
{
    private const string PIPELINES = __DIR__ . '/Fixtures/pipelines.php';

    private const string PROJECT = __DIR__ . '/Fixtures/Project';

    public function testExportPrintsEachPipelinesDocumentByName(): void
    {
        $output = (string) shell_exec(sprintf(
            '%s %s export --pipelines %s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(self::bin()),
            escapeshellarg(self::PIPELINES),
        ));
        $exported = json_decode($output, true);

        self::assertIsArray($exported);
        self::assertSame(['Check'], array_keys($exported));
        self::assertIsArray($exported['Check']);
        self::assertSame(
            ['turnout.pipeline/1', 'Check'],
            [$exported['Check']['format'] ?? null, $exported['Check']['name'] ?? null],
        );
        $document = json_decode($output, false, flags: JSON_THROW_ON_ERROR);
        self::assertInstanceOf(stdClass::class, $document);
        Documents::assertValidJson(json_encode($document->Check, JSON_THROW_ON_ERROR));
    }

    public function testViewServesTheViewerAndThePipelines(): void
    {
        $port = self::freePort();
        $server = proc_open(
            [PHP_BINARY, self::bin(), 'view', '--port', (string) $port, '--pipelines', self::PIPELINES],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($server);
        try {
            $names = self::get($port, '/api/pipelines');
            $pipeline = json_decode(self::get($port, '/api/pipeline?name=Check'), true);
            $page = self::get($port, '/Check');
        } finally {
            // stopping the command stops the server it runs
            proc_terminate($server);
            proc_close($server);
        }

        self::assertSame('["Check"]', $names);
        self::assertIsArray($pipeline);
        self::assertSame('turnout.pipeline/1', $pipeline['format'] ?? null);
        self::assertStringContainsString('<div id="root">', $page, 'the viewer, for any address');
    }

    public function testStoppingViewStopsItsServerToo(): void
    {
        $port = self::freePort();
        $stop = self::start(['view', '--port', (string) $port], []);
        self::get($port, '/api/pipelines');
        // a SIGTERM to the command alone (not to its process group, as Ctrl+C in a terminal is)
        $stop();

        $answered = @fsockopen('127.0.0.1', $port, $code, $message, 1.0);
        self::assertFalse($answered, 'nothing listens on the port any more');
    }

    public function testServeAnswersWithTheProjectsFrontController(): void
    {
        $folder = self::folder();
        $port = self::freePort();
        $stop = self::start(['serve', '--port', (string) $port], ['TURNOUT_TRACES' => $folder]);
        try {
            $hello = self::get($port, '/hello/ada');
            $missing = self::get($port, '/nowhere');
        } finally {
            $stop();
        }
        $labels = array_column(new Traces($folder)->runs('Hello API'), 'label');
        self::remove($folder);

        self::assertSame(['Hello, ada!', '{"title":"Not Found","status":404}'], [$hello, $missing]);
        self::assertSame(['GET (no route)', 'GET /hello/{name}'], $labels, 'kept by the Traces its services define');
    }

    public function testExportInAProjectPrintsItsApplicationAndItsCommands(): void
    {
        $process = proc_open(
            [PHP_BINARY, self::bin(), 'export'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            self::PROJECT,
        );
        self::assertIsResource($process);
        $exported = json_decode((string) stream_get_contents($pipes[1]), true);
        proc_close($process);

        self::assertIsArray($exported);
        self::assertSame(['Hello API', 'Greet command'], array_keys($exported));
    }

    public function testViewInAProjectServesItsPipelinesAndTheRunsKept(): void
    {
        $folder = self::folder();
        Kernel::boot(self::PROJECT, [Traces::class => new Traces($folder, Keep::Every)])
            ->handle(new Psr17Factory()->createServerRequest('GET', '/hello/ada'));
        $port = self::freePort();
        $stop = self::start(['view', '--port', (string) $port], ['TURNOUT_TRACES' => $folder]);
        try {
            $names = self::get($port, '/api/pipelines');
            $runs = json_decode(self::get($port, '/api/runs?name=' . rawurlencode('Hello API')), true);
        } finally {
            $stop();
        }
        self::remove($folder);

        self::assertSame('["Greet command","Hello API"]', $names, 'in alphabetical order');
        self::assertIsArray($runs);
        self::assertSame(['GET /hello/{name}'], array_column($runs, 'label'));
        self::assertSame([true], array_column($runs, 'versionKept'), 'replayable on the pipeline exported');
    }

    public function testViewLinksFilesToTheEditorOnlyWhenOneIsGiven(): void
    {
        $port = self::freePort();
        $stop = self::start(['view', '--port', (string) $port], []);
        try {
            $none = self::get($port, '/api/editor');
            $pipeline = self::get($port, '/api/pipeline?name=' . rawurlencode('Hello API'));
        } finally {
            $stop();
        }
        $port = self::freePort();
        $stop = self::start(['view', '--port', (string) $port, '--editor', 'zed'], []);
        try {
            $zed = self::get($port, '/api/editor');
        } finally {
            $stop();
        }

        self::assertSame('{"link":null}', $none);
        self::assertSame('{"link":"zed://file' . realpath(self::PROJECT) . '/{file}:{line}"}', $zed);
        $document = json_decode($pipeline, true);
        self::assertIsArray($document);
        self::assertStringNotContainsString(
            (string) realpath(self::PROJECT),
            $pipeline,
            'the document: files relative to the project',
        );
        preg_match_all('/"file":"([^"]+)"/', $pipeline, $files);
        self::assertContains(
            'SayHello.php',
            $files[1],
            'a class of the project (it made the route): its path in the project',
        );
        self::assertSame(
            [],
            array_filter($files[1], static fn (string $file): bool => str_ends_with($file, 'Route.php')),
            'a class outside the project and its installed packages: no file, never a name a link would not find',
        );
    }

    public function testViewTriesScenariosInAProjectWithBehat(): void
    {
        $root = TriedProject::make();
        $port = self::freePort();
        $stop = self::start(['view', '--port', (string) $port], [], $root);
        try {
            $steps = json_decode(self::get($port, '/api/try/steps'), true);
            $title = rawurlencode('Visit › Each visit is counted');
            $scenario = json_decode(self::get($port, "/api/try/scenario?title=$title"), true);
            $try = "When ada visits\nThen it is visit number 1";
            $tried = json_decode(self::post($port, '/api/try', $try, "http://127.0.0.1:$port"), true);
            $elsewhere = self::post($port, '/api/try', 'When ada visits', 'https://example.com');
            $runs = json_decode(self::get($port, '/api/runs?name=Visit'), true);
        } finally {
            $stop();
        }
        TriedProject::remove($root);

        self::assertIsArray($steps);
        self::assertIsArray($steps[0]);
        self::assertSame(':name has visited :times time(s)', $steps[0]['pattern'] ?? null);
        self::assertIsArray($scenario);
        self::assertIsArray($scenario[0]);
        self::assertSame(['grace', '1'], $scenario[0]['values'] ?? null);
        self::assertIsArray($tried);
        self::assertTrue($tried['passed'] ?? null, json_encode($tried, JSON_THROW_ON_ERROR));
        self::assertIsArray($tried['runs'] ?? null);
        self::assertCount(1, $tried['runs']);
        self::assertSame('{"error":"a try is run from the viewer\'s own page, at 127.0.0.1 or localhost"}', $elsewhere);
        self::assertIsArray($runs);
        self::assertCount(1, $runs, 'the try\'s run, listed');
        self::assertSame([true], array_column($runs, 'example'));
    }

    public function testViewOffersNoTriesInProduction(): void
    {
        $root = TriedProject::make('prod');
        $port = self::freePort();
        $stop = self::start(['view', '--port', (string) $port], [], $root);
        try {
            $steps = self::get($port, '/api/try/steps');
        } finally {
            $stop();
        }
        TriedProject::remove($root);

        self::assertSame('{"error":"no tries: this viewer was started without them"}', $steps);
    }

    public function testViewRunsPiecesOfCodeInTheScratchpadOfAProject(): void
    {
        $root = ScratchedProject::make();
        $port = self::freePort();
        $stop = self::start(['view', '--port', (string) $port], [], $root);
        $page = "http://127.0.0.1:$port";
        try {
            $services = json_decode(self::get($port, '/api/scratch/services'), true);
            $code = 'run(Visit::class, new Visitor("ada"))';
            $ran = json_decode(self::post(
                $port,
                '/api/scratch',
                json_encode(['code' => $code, 'services' => 'tests/services.php'], JSON_THROW_ON_ERROR),
                $page,
                'application/json',
            ), true);
            $pieces = json_decode(self::post(
                $port,
                '/api/scratch/piece',
                json_encode(['name' => 'visit', 'code' => $code], JSON_THROW_ON_ERROR),
                $page,
                'application/json',
            ), true);
            $piece = json_decode(self::get($port, '/api/scratch/piece?name=visit'), true);
            $elsewhere = self::post($port, '/api/scratch', '{"code": "1"}', 'https://example.com', 'application/json');
        } finally {
            $stop();
        }
        $kept = is_file("$root/var/scratch/visit.php");
        ScratchedProject::remove($root);

        self::assertSame(['tests/services.php'], $services);
        self::assertIsArray($ran);
        self::assertArrayHasKey('thrown', $ran);
        self::assertNull($ran['thrown'], json_encode([$ran['thrown'], $ran['output'] ?? null], JSON_THROW_ON_ERROR));
        self::assertIsString($ran['html'] ?? null);
        self::assertStringContainsString('Greeting', $ran['html']);
        self::assertIsArray($ran['runs'] ?? null);
        self::assertCount(1, $ran['runs'], 'its run, to replay');
        self::assertIsArray($ran['pipelines'] ?? null);
        self::assertCount(1, $ran['pipelines'], 'the pipeline it ran on');
        self::assertIsArray($pieces);
        self::assertSame(['visit'], array_column($pieces, 'name'));
        self::assertSame(['name' => 'visit', 'code' => $code], $piece);
        self::assertTrue($kept, 'in var/scratch/');
        self::assertSame(
            '{"error":"the scratchpad runs code for the viewer\'s own page only, at 127.0.0.1 or localhost"}',
            $elsewhere,
        );
    }

    public function testViewOffersNoScratchpadInProduction(): void
    {
        $root = ScratchedProject::make('prod');
        $port = self::freePort();
        $stop = self::start(['view', '--port', (string) $port], [], $root);
        try {
            $services = self::get($port, '/api/scratch/services');
        } finally {
            $stop();
        }
        ScratchedProject::remove($root);

        self::assertSame('{"error":"no scratchpad: this viewer was started without one"}', $services);
    }

    public function testPlanServesThePlannerOnTheProjectsComponents(): void
    {
        $root = ScratchedProject::make();
        $port = self::freePort();
        $stop = self::start(['plan', '--port', (string) $port], [], $root);
        try {
            $page = self::get($port, '/');
            $palette = json_decode(self::get($port, '/api/palette'), true);
            $project = json_decode(self::get($port, '/api/project'), true);
            $draft = '{"name": "visit", "draft": {}}';
            $elsewhere = self::post($port, '/api/draft', $draft, 'https://example.com', 'application/json');
        } finally {
            // stopping the command stops the planner's server too
            $stop();
        }
        $answered = @fsockopen('127.0.0.1', $port, $code, $message, 1.0);
        $folder = realpath($root);
        ScratchedProject::remove($root);

        self::assertStringContainsString('<title>Turnout planner</title>', $page);
        self::assertIsArray($palette);
        self::assertIsArray($palette['components'] ?? null);
        $components = array_column($palette['components'], 'kind', 'class');
        self::assertSame('component', $components[CountVisit::class] ?? null, 'a step of the project\'s own');
        self::assertSame('pipeline', $components[Visit::class] ?? null, 'a class making a pipeline');
        self::assertIsArray($project);
        self::assertSame($folder, $project['root'] ?? null, 'planning in the project\'s folder');
        self::assertSame('{"error":"the planner answers only the planner\'s own page"}', $elsewhere);
        self::assertFalse($answered, 'nothing listens on the port any more');
    }

    public function testPlanIsRefusedInProduction(): void
    {
        $root = ScratchedProject::make('prod');
        exec(
            sprintf(
                'cd %s && %s %s plan 2>&1',
                escapeshellarg($root),
                escapeshellarg(PHP_BINARY),
                escapeshellarg(self::bin()),
            ),
            $output,
            $status,
        );
        ScratchedProject::remove($root);

        self::assertSame(1, $status);
        self::assertStringContainsString(
            'The planner is for development, and this project\'s APP_ENV is prod',
            (string) preg_replace('/\s+/', ' ', implode("\n", $output)),
        );
    }

    public function testPlanWithNoEnvFileSaysHowToStartItForDevelopment(): void
    {
        $root = ScratchedProject::make();
        unlink("$root/.env");
        exec(
            sprintf(
                'cd %s && %s %s plan 2>&1',
                escapeshellarg($root),
                escapeshellarg(PHP_BINARY),
                escapeshellarg(self::bin()),
            ),
            $output,
            $status,
        );
        ScratchedProject::remove($root);

        self::assertSame(1, $status);
        self::assertStringContainsString(
            'this project has no .env and no APP_ENV, which reads as prod: '
            . 'start it with APP_ENV=dev vendor/bin/turnout plan',
            (string) preg_replace('/\s+/', ' ', implode("\n", $output)),
        );
    }

    public function testViewRefusesAnEditorItDoesNotKnow(): void
    {
        exec(
            sprintf(
                'cd %s && %s %s view --editor notepad 2>&1',
                escapeshellarg(self::PROJECT),
                escapeshellarg(PHP_BINARY),
                escapeshellarg(self::bin()),
            ),
            $output,
            $status,
        );

        self::assertSame(2, $status, 'used wrongly');
        self::assertStringContainsString(
            '--editor is vscode, zed, phpstorm, or an address with {file} and {line}',
            (string) preg_replace('/\s+/', ' ', implode("\n", $output)),
        );
    }

    /**
     * The command started in the project's folder; the function stopping it (and PHP's built-in
     * server it runs as a child).
     *
     * @param list<string> $arguments
     * @param array<string, string> $environment
     * @return Closure(): void
     */
    private static function start(array $arguments, array $environment, string $folder = self::PROJECT): Closure
    {
        $process = proc_open(
            [PHP_BINARY, self::bin(), ...$arguments],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
            $folder,
            $environment + getenv(),
        );
        self::assertIsResource($process);

        return static function () use ($process): void {
            proc_terminate($process);
            proc_close($process);
        };
    }

    private static function folder(): string
    {
        return sys_get_temp_dir() . '/turnout-command-' . bin2hex(random_bytes(4));
    }

    private static function remove(string $folder): void
    {
        array_map(unlink(...), glob("$folder/*/*.json") ?: []);
        array_map(rmdir(...), glob("$folder/*", GLOB_ONLYDIR) ?: []);
        @rmdir($folder);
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

    /** What the server answers, once it is up (an error's body too). */
    private static function get(int $port, string $path): string
    {
        for ($tries = 0; $tries < 50; $tries++) {
            $body = @file_get_contents(
                "http://127.0.0.1:$port$path",
                false,
                stream_context_create(['http' => ['ignore_errors' => true]]),
            );
            if ($body !== false) {
                return $body;
            }
            usleep(100_000);
        }
        self::fail("nothing answered on port $port");
    }

    /** What the server answers a POST from a page (`Origin`), once it is up. */
    private static function post(
        int $port,
        string $path,
        string $body,
        string $origin,
        string $type = 'text/plain',
    ): string {
        self::get($port, '/api/editor');
        $answer = @file_get_contents(
            "http://127.0.0.1:$port$path",
            false,
            stream_context_create(['http' => [
                'method' => 'POST',
                'header' => "Content-Type: $type\r\nOrigin: $origin",
                'content' => $body,
                'ignore_errors' => true,
                'timeout' => 60,
            ]]),
        );

        return $answer === false ? '' : $answer;
    }
}
