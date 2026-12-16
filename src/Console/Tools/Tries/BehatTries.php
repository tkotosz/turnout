<?php

declare(strict_types=1);

namespace Turnout\Console\Tools\Tries;

use DateTimeImmutable;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Turnout\Environment;
use Turnout\Viewer\Document;
use Turnout\Viewer\Folders;
use Turnout\Viewer\ScenarioStep;
use Turnout\Viewer\StepOutcome;
use Turnout\Viewer\Tries;
use Turnout\Viewer\TryResult;

/**
 * Trying a scenario from the viewer (`turnout view`), with the project's Behat: the steps its
 * suites define (`behat --definitions i`), a scenario of `features/` found by the label its
 * example runs are kept under, and a try run as the tests run, by `vendor/bin/behat` in a process
 * of its own (a change to the code is in the next try).
 *
 * A try is written into `var/tries/<id>/try.feature` (one scenario, `Try <id>`, in the feature
 * `Tries`) and run with `TURNOUT_EXAMPLES=var/tries/<id>` in its environment: the test container
 * keeps its runs there, as it keeps the examples in `var/examples/` with `TURNOUT_EXAMPLES=1`.
 * Behat's output is kept beside them (`output.txt`). The newest tries are kept, the older ones
 * removed.
 *
 * Behat is only run, never loaded: the framework has no Behat dependency. A try runs in the suite
 * defining all its steps, its paths set to the try's folder (`BEHAT_PARAMS`): a suite whose
 * `paths` behat.php sets itself can't run one.
 */
final readonly class BehatTries implements Tries
{
    /** where the tries are kept, in the project's folder */
    public const string FOLDER = 'var/tries';

    /** how many tries are kept: the newest */
    public const int KEPT = 20;

    private const string ID = '/^\d{8}-\d{6}-\d{6}-[0-9a-f]{4}$/';
    private const string SECTION =
        '/^(Feature|Rule|Background|Scenario Outline|Scenario Template|Scenarios?|Examples?):/';
    private const string STEP = '/^(Given|When|Then|And|But|\*)\s+(.+)$/';

    /**
     * @param string $root the project's folder
     * @param ?string $behat Behat's command, the project's `vendor/bin/behat` when not given
     * @param int $kept how many tries are kept
     * @param int $seconds how long a run of Behat may take before it is stopped
     */
    public function __construct(
        private string $root,
        private ?string $behat = null,
        private int $kept = self::KEPT,
        private int $seconds = 120,
    ) {
    }

    /**
     * Whether a project can try scenarios: it has Behat (`vendor/bin/behat`, and `behat.php` or
     * `behat.dist.php`), and does not run in production (`APP_ENV`).
     */
    public static function offered(string $root): bool
    {
        return (is_file("$root/behat.php") || is_file("$root/behat.dist.php"))
            && is_file("$root/vendor/bin/behat")
            && !Environment::of($root)->isProduction();
    }

    /** @throws RuntimeException when Behat can't list its steps */
    public function steps(): array
    {
        return $this->definitions()->steps();
    }

    /** @throws RuntimeException when Behat can't list its steps */
    public function scenario(string $title): ?array
    {
        $lines = Features::read($this->featureFiles())->scenario($title);
        if ($lines === null) {
            return null;
        }
        $definitions = $this->definitions();

        return array_map(
            static function (Line $line) use ($definitions): ScenarioStep {
                [$definition, $values] = $definitions->matching($line->text) ?? [null, []];

                return new ScenarioStep($line->keyword, $line->text, $definition?->step, $values, $line->argument);
            },
            $lines,
        );
    }

    /** @throws RuntimeException when Behat can't list its steps, or the try can't be written */
    public function run(string $steps): TryResult
    {
        $texts = [];
        $block = null;
        foreach (preg_split('/\R/', $steps) ?: [] as $line) {
            $trimmed = trim($line);
            if ($block !== null) {
                $block = str_starts_with($trimmed, $block) ? null : $block;
            } elseif (str_starts_with($trimmed, '"""') || str_starts_with($trimmed, '```')) {
                $block = str_starts_with($trimmed, '```') ? '```' : '"""';
            } elseif (preg_match(self::SECTION, $trimmed) === 1 || str_starts_with($trimmed, '@')) {
                return new TryResult(false, "A try is the steps of one scenario, without this line: $trimmed\n");
            } elseif (preg_match(self::STEP, $trimmed, $step) === 1) {
                $texts[] = $step[2];
            }
        }
        if ($texts === []) {
            return new TryResult(false, "No steps: a try is a scenario's Given, When and Then lines.\n");
        }
        $suite = $this->definitions()->suiteFor($texts);
        if ($suite === null) {
            return new TryResult(false, "No steps are defined: behat --definitions l lists none.\n");
        }

        $id = new DateTimeImmutable()->format('Ymd-His-u') . '-' . bin2hex(random_bytes(2));
        $folder = self::FOLDER . "/$id";
        $path = "$this->root/$folder";
        $written = @mkdir($path, 0777, true)
            && @file_put_contents("$path/try.feature", self::feature($id, $steps)) !== false;
        if (!$written) {
            throw new RuntimeException("Can't write the try into $path");
        }
        $this->removeOld();

        $params = json_decode((string) getenv('BEHAT_PARAMS'), true);
        [$passed, $output] = $this->behat(
            // an undefined or pending step fails it; each step's outcome, a character each, in a file
            [
                '--strict',
                '--format=pretty',
                '--out=std',
                '--format=progress',
                "--out=$folder/progress.txt",
                "$folder/try.feature",
            ],
            [
                'TURNOUT_EXAMPLES' => $folder,
                // the suite's features are the try's
                'BEHAT_PARAMS' => json_encode(array_replace_recursive(
                    is_array($params) ? $params : [],
                    ['suites' => [$suite => ['paths' => [$path]]]],
                ), JSON_THROW_ON_ERROR),
            ],
            "$path/output.txt",
        );
        if (!$passed && str_contains($output, 'No specifications found')) {
            $output .= "\nA try runs in the suite \"$suite\", its paths set to the try's folder: "
                . "behat.php setting the suite's own paths keeps it from running there.\n";
        }

        return new TryResult($passed, $output, self::documents($path), self::outcomes("$path/progress.txt"));
    }

    /**
     * Each step's outcome, in order, from Behat's progress format (a character a step, `.`
     * passed, `F` failed, `-` skipped, `U` undefined, `P` pending, before its summary); none when
     * it wrote none.
     *
     * @return list<StepOutcome>
     */
    public static function outcomes(string $file): array
    {
        $progress = @file_get_contents($file);
        if ($progress === false) {
            return [];
        }
        // the characters come before the first empty line (a line of 70, then its count; the summary after)
        $head = strstr($progress, "\n\n", true);
        $outcomes = [];
        foreach (str_split($head === false ? $progress : $head) as $character) {
            $outcome = match ($character) {
                '.' => StepOutcome::Passed,
                'F' => StepOutcome::Failed,
                '-' => StepOutcome::Skipped,
                'U' => StepOutcome::Undefined,
                'P' => StepOutcome::Pending,
                default => null,
            };
            if ($outcome !== null) {
                $outcomes[] = $outcome;
            }
        }

        return $outcomes;
    }

    private function definitions(): Definitions
    {
        [$listed, $listing] = $this->behat(['--definitions', 'i']);
        if (!$listed) {
            throw new RuntimeException("behat --definitions i failed:\n$listing");
        }

        return Definitions::parse($listing);
    }

    /**
     * Runs Behat in the project's folder, stopped when it takes too long.
     *
     * @param list<string> $arguments
     * @param array<string, string> $environment variables added to this process's
     * @param ?string $file where its output is kept; a temporary file when not given
     * @return array{bool, string} whether it ended well (exit code 0), and its output
     * @throws RuntimeException when it can't be started
     */
    private function behat(array $arguments, array $environment = [], ?string $file = null): array
    {
        $output = $file === null ? tmpfile() : @fopen($file, 'w+');
        if ($output === false) {
            throw new RuntimeException('Behat can\'t be run: no file for its output');
        }
        $command = [
            PHP_BINARY,
            $this->behat ?? "$this->root/vendor/bin/behat",
            '--no-colors',
            '--no-interaction',
            '--no-snippets',
            ...$arguments,
        ];
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => $output, 2 => $output],
            $pipes,
            $this->root,
            [...getenv(), ...$environment],
        );
        if ($process === false) {
            throw new RuntimeException('Behat can\'t be run: ' . implode(' ', $command));
        }
        fclose($pipes[0]);
        $deadline = microtime(true) + $this->seconds;
        $stopped = false;
        // the status of an ended process is given once: the call that sees it end keeps it
        while (($status = proc_get_status($process))['running']) {
            if (!$stopped && microtime(true) > $deadline) {
                proc_terminate($process);
                $stopped = true;
            }
            usleep(20_000);
        }
        proc_close($process);
        rewind($output);
        $said = (string) stream_get_contents($output);
        fclose($output);
        if ($stopped) {
            $said .= "\nStopped: Behat ran longer than $this->seconds seconds.\n";
        }

        return [!$stopped && $status['exitcode'] === 0, $said];
    }

    /** The tries past the newest ones kept, removed. */
    private function removeOld(): void
    {
        $tries = array_filter(
            glob("$this->root/" . self::FOLDER . '/*', GLOB_ONLYDIR) ?: [],
            static fn (string $folder): bool => preg_match(self::ID, basename($folder)) === 1,
        );
        rsort($tries);
        foreach (array_slice($tries, $this->kept) as $old) {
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

    /**
     * The feature files a scenario is looked for in: `features/`, and the tries kept (a try's run
     * is tried again from its own steps).
     *
     * @return list<string>
     */
    private function featureFiles(): array
    {
        $features = [];
        if (is_dir("$this->root/features")) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator("$this->root/features", FilesystemIterator::SKIP_DOTS),
            );
            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                if ($file->getExtension() === 'feature') {
                    $features[] = $file->getPathname();
                }
            }
        }
        sort($features);

        return [...$features, ...glob("$this->root/" . self::FOLDER . '/*/try.feature') ?: []];
    }

    /** A try's feature file: its steps, as one scenario. */
    private static function feature(string $id, string $steps): string
    {
        $lines = array_map(
            static fn (string $line): string => rtrim($line) === '' ? '' : '    ' . rtrim($line),
            preg_split('/\R/', trim($steps, "\r\n")) ?: [],
        );

        return "Feature: Tries\n"
            . "  Steps put together in the viewer (turnout view), run as the application tests run.\n\n"
            . "  Scenario: Try $id\n"
            . implode("\n", $lines) . "\n";
    }

    /**
     * The documents a try kept: its runs, and the pipelines they ran on.
     *
     * @return list<Document>
     */
    private static function documents(string $path): array
    {
        $documents = [];
        foreach (new Folders([], [$path])->documents() as $document) {
            $documents[] = $document;
        }

        return $documents;
    }
}
