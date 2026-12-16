<?php

declare(strict_types=1);

namespace Turnout\Console\Tools\Scratchpad;

use DateTimeImmutable;
use FilesystemIterator;
use InvalidArgumentException;
use Psy\Shell as PsySH;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Turnout\Console\Tools\ShellAnswer;
use Turnout\Environment;
use Turnout\Viewer\Document;
use Turnout\Viewer\Folders;
use Turnout\Viewer\Scratchpad;
use Turnout\Viewer\ScratchResult;
use Turnout\Viewer\Thrown;

/**
 * The viewer's scratchpad (`turnout view`), in a project in development: a piece of code run by
 * `turnout shell --execute '<code>' --json` in a process of its own (a change to the code is in
 * the next run), with a services file laid over the container, or none; its answer (`ShellAnswer`)
 * given to the viewer, with the documents of the runs it kept.
 *
 * The services files offered: those the project has beside its own (`config/services.php`),
 * `tests/services*.php` and `config/services*.php`, `tests/services.php` first. A run gets
 * `TURNOUT_EXAMPLES=var/scratch/runs/<id>` in its environment: a services file keeping runs on
 * demand (a test container, as for the example runs) keeps them there; the project's own
 * container keeps them where its `Traces` says (`var/traces`). The newest of those folders are
 * kept, the older ones removed. The pieces of code are kept in `var/scratch/` (`ScratchPieces`).
 */
final readonly class ShellScratchpad implements Scratchpad
{
    /** where the pieces of code are kept, in the project's folder */
    public const string FOLDER = 'var/scratch';

    /** where the runs of a services file keeping them on demand are kept, a folder for each piece run */
    public const string RUNS = self::FOLDER . '/runs';

    /** how many of those folders are kept: the newest */
    public const int RUNS_KEPT = 20;

    /** how many seconds a piece of code stopped for running too long has to end before it is killed */
    public const int GRACE = 2;

    private const string ID = '/^\d{8}-\d{6}-\d{6}-[0-9a-f]{4}$/';

    private ScratchPieces $pieces;

    /**
     * @param string $root the project's folder
     * @param ?string $turnout the turnout command, the project's `vendor/bin/turnout` when not given
     * @param int $seconds how long a piece of code may run before it is stopped
     */
    public function __construct(
        private string $root,
        private ?string $turnout = null,
        private int $seconds = 60,
        int $piecesKept = ScratchPieces::KEPT,
    ) {
        $this->pieces = new ScratchPieces("$root/" . self::FOLDER, $piecesKept);
    }

    /**
     * Whether a project can run pieces of code from the viewer: it has the turnout command
     * (`vendor/bin/turnout`) and PsySH, and does not run in production (`APP_ENV`).
     */
    public static function offered(string $root): bool
    {
        return is_file("$root/vendor/bin/turnout")
            && class_exists(PsySH::class)
            && !Environment::of($root)->isProduction();
    }

    public function servicesFiles(): array
    {
        $files = [];
        foreach (['tests', 'config'] as $folder) {
            $found = glob("$this->root/$folder/services*.php") ?: [];
            sort($found);
            foreach ($found as $file) {
                $files[] = "$folder/" . basename($file);
            }
        }
        $files = array_values(array_diff($files, ['config/services.php', 'tests/services.php']));

        return is_file("$this->root/tests/services.php") ? ['tests/services.php', ...$files] : $files;
    }

    /**
     * @throws InvalidArgumentException when the services file is not one offered
     * @throws RuntimeException when the shell can't be started
     */
    public function run(string $code, ?string $services): ScratchResult
    {
        if ($services !== null && !in_array($services, $this->servicesFiles(), true)) {
            throw new InvalidArgumentException("Not a services file the scratchpad offers: $services");
        }
        $id = new DateTimeImmutable()->format('Ymd-His-u') . '-' . bin2hex(random_bytes(2));
        [$stdout, $stderr, $stopped] = $this->shell(
            ['shell', '--execute', $code, '--json', ...($services === null ? [] : ['--services', $services])],
            ['TURNOUT_EXAMPLES' => self::RUNS . "/$id"],
        );
        $result = $this->result($stdout, $stderr, $stopped);
        $this->removeOld();

        return $result;
    }

    public function saved(): array
    {
        return $this->pieces->saved();
    }

    public function load(string $name): ?string
    {
        return $this->pieces->load($name);
    }

    public function save(string $name, string $code): void
    {
        $this->pieces->save($name, $code);
    }

    /** The shell's answer (the last thing it wrote), and what came before it and on its error output. */
    private function result(string $stdout, string $stderr, bool $stopped): ScratchResult
    {
        $at = strrpos($stdout, '{"html":');
        $answer = $at === false ? null : json_decode(substr($stdout, $at), true);
        if ($stopped || !is_array($answer)) {
            return new ScratchResult(null, $stdout . $stderr, new Thrown(
                RuntimeException::class,
                $stopped
                    ? "Stopped: the code ran longer than $this->seconds seconds"
                    : 'turnout shell gave no answer: what it wrote is under the code',
                ShellAnswer::CODE,
                1,
            ));
        }
        $html = $answer['html'] ?? null;
        $output = substr($stdout, 0, (int) $at) . (is_string($answer['output'] ?? null) ? $answer['output'] : '');
        $exit = $answer['exit'] ?? 0;
        $thrown = $answer['thrown'] ?? null;
        $thrown = is_array($thrown) ? new Thrown(
            is_string($thrown['class'] ?? null) ? $thrown['class'] : 'Error',
            is_string($thrown['message'] ?? null) ? $thrown['message'] : '',
            is_string($thrown['file'] ?? null) ? $thrown['file'] : ShellAnswer::CODE,
            is_int($thrown['line'] ?? null) ? $thrown['line'] : 1,
        ) : null;
        if ($thrown === null && is_int($exit) && $exit !== 0) {
            $output .= "Exited with code $exit.\n";
        }

        return new ScratchResult(
            is_string($html) ? $html : null,
            $output . $stderr,
            $thrown,
            $this->documents(is_array($answer['runs'] ?? null) ? $answer['runs'] : []),
        );
    }

    /**
     * The documents of the runs kept: each run's, and that of the pipeline it ran on.
     *
     * @param array<mixed> $runs
     * @return list<Document>
     */
    private function documents(array $runs): array
    {
        $files = [];
        foreach ($runs as $run) {
            foreach (['file', 'pipelineFile'] as $key) {
                $file = is_array($run) && is_string($run[$key] ?? null) ? $run[$key] : null;
                if ($file !== null) {
                    $files[] = str_starts_with($file, '/') ? $file : "$this->root/$file";
                }
            }
        }
        $documents = [];
        foreach (new Folders(array_values(array_unique($files)))->documents() as $document) {
            $documents[] = $document;
        }

        return $documents;
    }

    /**
     * Runs the turnout command in the project's folder, stopped when it takes too long.
     *
     * @param list<string> $arguments
     * @param array<string, string> $environment variables added to this process's
     * @return array{string, string, bool} what it wrote, on its output and its error output, and
     *     whether it was stopped
     * @throws RuntimeException when it can't be started
     */
    private function shell(array $arguments, array $environment): array
    {
        $command = [PHP_BINARY, $this->turnout ?? "$this->root/vendor/bin/turnout", ...$arguments];
        $failed = new RuntimeException('turnout shell can\'t be run: ' . implode(' ', array_slice($command, 0, 3)));
        $stdout = tmpfile();
        $stderr = tmpfile();
        if ($stdout === false || $stderr === false) {
            throw $failed;
        }
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => $stdout, 2 => $stderr],
            $pipes,
            $this->root,
            [...getenv(), ...$environment],
        );
        if ($process === false) {
            throw $failed;
        }
        fclose($pipes[0]);
        $deadline = microtime(true) + $this->seconds;
        $stopped = false;
        $killed = false;
        while (proc_get_status($process)['running']) {
            $late = microtime(true) - $deadline;
            if (!$stopped && $late > 0) {
                // asked to stop (SIGTERM); killed (SIGKILL) when it does not, as code handling SIGTERM may
                proc_terminate($process);
                $stopped = true;
            } elseif (!$killed && $late > self::GRACE) {
                proc_terminate($process, 9);
                $killed = true;
            }
            usleep(10_000);
        }
        proc_close($process);
        $said = [];
        foreach ([$stdout, $stderr] as $stream) {
            rewind($stream);
            $said[] = (string) stream_get_contents($stream);
            fclose($stream);
        }

        return [$said[0], $said[1], $stopped];
    }

    /** The folders of runs past the newest ones kept, removed. */
    private function removeOld(): void
    {
        $folders = array_filter(
            glob("$this->root/" . self::RUNS . '/*', GLOB_ONLYDIR) ?: [],
            static fn (string $folder): bool => preg_match(self::ID, basename($folder)) === 1,
        );
        rsort($folders);
        foreach (array_slice($folders, self::RUNS_KEPT) as $old) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($old, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
            }
            @rmdir($old);
        }
    }
}
