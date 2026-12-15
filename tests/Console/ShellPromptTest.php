<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * `turnout shell` at its prompt, in a terminal (util-linux's `script` gives the process one), one
 * line typed after another: the line it starts with, and a change one line makes seen by the next
 * (PsySH runs the session in a fork of the process when PHP has pcntl).
 */
final class ShellPromptTest extends TestCase
{
    private const string PROJECT = __DIR__ . '/../Fixtures/Shell';

    private string $home;

    protected function setUp(): void
    {
        if (!is_executable('/usr/bin/script')) {
            self::markTestSkipped('needs util-linux\'s script, to give the shell a terminal');
        }
        // PsySH's configuration and history: the test's own
        $this->home = sys_get_temp_dir() . '/turnout-prompt-' . bin2hex(random_bytes(4));
        mkdir($this->home);
        file_put_contents("$this->home/config.php", "<?php return ['pager' => false];");
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->home, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->home);
    }

    public function testTheLineItStartsWithAndAChangeSeenByTheNextLine(): void
    {
        [$code, $session] = $this->session(
            ['--services', 'tests/services.php'],
            [
                '$greeting = run(Visit::class, new Visitor("ada"))',
                '$container->get(Visits::class)->of("ada")',
                'exit',
            ],
        );

        self::assertSame(0, $code, $session);
        self::assertStringContainsString(
            'The container: config/services.php, tests/services.php laid over it (APP_ENV dev). '
            . 'At hand: $container, $pipelines, run(<class or pipeline>, $input).',
            $session,
        );
        self::assertMatchesRegularExpression(
            '/> \$greeting = run\(Visit::class, new Visitor\("ada"\)\)\s+'
            . 'Visit  CheckName ✓ › CountVisit ✓  [\d.]+ ms\s+'
            . '= Turnout\\\\Tests\\\\Fixtures\\\\Shell\\\\App\\\\Greeting \{#\d+\s+\+name: "ada",\s+\+visits: 1,/',
            $session,
        );
        self::assertMatchesRegularExpression(
            '/> \$container->get\(Visits::class\)->of\("ada"\)\s+= 1\s/',
            $session,
            'the visit the line before counted is there',
        );
    }

    /**
     * The shell run in the project, each line typed once it prompts: its exit code, and the
     * session as the terminal showed it.
     *
     * @param list<string> $options
     * @param list<string> $lines
     * @return array{int, string}
     */
    private function session(array $options, array $lines): array
    {
        $command = implode(' ', array_map(escapeshellarg(...), [
            PHP_BINARY,
            dirname(__DIR__, 2) . '/bin/turnout',
            'shell',
            ...$options,
        ]));
        $process = proc_open(
            ['/usr/bin/script', '-qec', $command, '/dev/null'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            self::PROJECT,
            [
                'PATH' => (string) getenv('PATH'),
                'HOME' => $this->home,
                'XDG_CONFIG_HOME' => $this->home,
                'XDG_DATA_HOME' => $this->home,
                'PSYSH_CONFIG' => "$this->home/config.php",
                'TERM' => 'dumb',
                'APP_ENV' => 'dev',
            ],
        );
        self::assertIsResource($process);
        stream_set_blocking($pipes[1], false);
        $session = '';
        foreach ($lines as $typed => $line) {
            $session = self::readUntil($pipes[1], $session, $typed + 1);
            fwrite($pipes[0], "$line\n");
        }
        $session = self::readUntil($pipes[1], $session, PHP_INT_MAX);
        fclose($pipes[0]);
        $code = proc_close($process);

        return [$code, str_replace("\r", '', (string) preg_replace('/\e\[[0-9;?]*[a-zA-Z]/', '', $session))];
    }

    /**
     * What the terminal showed, read until it prompts for the nth time (or it ends, or 10 seconds
     * pass).
     *
     * @param resource $output
     */
    private static function readUntil($output, string $session, int $prompts): string
    {
        $until = microtime(true) + 10;
        while (substr_count($session, "\n> ") < $prompts && microtime(true) < $until && !feof($output)) {
            $read = [$output];
            $none = null;
            if (stream_select($read, $none, $none, 0, 100_000) === 1) {
                $session .= (string) fread($output, 8192);
            }
        }

        return $session;
    }
}
