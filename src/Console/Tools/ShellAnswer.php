<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Psy\Exception\Exception as PsyException;
use Psy\Shell as PsySH;
use ReflectionClass;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\HtmlDumper;
use Throwable;

/**
 * What `turnout shell --execute '<code>' --json` answers, as one line of JSON: the code's result
 * as HTML (var-dumper's `HtmlDumper`, with the shell's casters: a page of its own, its style and
 * script in it), what it printed (`run()`'s summaries and PsySH's warnings among it), what it
 * threw, the runs it kept, and the exit code. The viewer's scratchpad (`turnout view`) runs a
 * piece of code this way.
 *
 *     {"html": "<pre class=sf-dump …", "output": "Visit  CheckName ✓ › CountVisit ✓  3.10 ms  run …\n",
 *      "thrown": null, "runs": [{"id": "…", "pipeline": "Visit", "file": "var/traces/visit/….json",
 *      "pipelineFile": "var/traces/_pipelines/visit-….json"}], "exit": 0}
 *
 * - `html` is null when the code gave no value: it threw, it exited, or it ended with a statement.
 * - `thrown` is `{class, message, file, line}`, or null. Thrown by the code itself (or by PsySH
 *   reading it: a parse error), its file is `scratch` and its line the code's: PsySH runs the code
 *   as it prints it again, so a statement written over several lines may move the line.
 * - `runs`: those `run()` kept, in the order they ran, their files relative to the project when
 *   they are in it.
 */
final readonly class ShellAnswer
{
    /** the file a piece of code's own lines are given in */
    public const string CODE = 'scratch';

    /**
     * @param ?array{class: string, message: string, file: string, line: int} $thrown
     * @param list<array{id: string, pipeline: string, file: string, pipelineFile: string}> $runs
     */
    private function __construct(
        private ?string $html,
        private string $output,
        private ?array $thrown,
        private array $runs,
        private int $exit,
    ) {
    }

    /**
     * The code gave a value.
     *
     * @param list<array{id: string, pipeline: string, file: string, pipelineFile: string}> $runs
     */
    public static function returned(mixed $value, ShellCasters $casters, string $output, array $runs): self
    {
        $cloner = new VarCloner();
        $cloner->addCasters($casters->casters());

        return new self((string) new HtmlDumper()->dump($cloner->cloneVar($value), true), $output, null, $runs, 0);
    }

    /**
     * The code gave no value: it ended with a statement (exit code 0), or exited (its code).
     *
     * @param list<array{id: string, pipeline: string, file: string, pipelineFile: string}> $runs
     */
    public static function none(string $output, array $runs, int $exit = 0): self
    {
        return new self(null, $output, null, $runs, $exit);
    }

    /**
     * The code threw (or the project could not be booted for it).
     *
     * @param string $root the project's folder, its real path: files are given relative to it
     * @param int $firstLine the line PsySH gives the code's first line
     * @param list<array{id: string, pipeline: string, file: string, pipelineFile: string}> $runs
     */
    public static function threw(Throwable $thrown, string $root, int $firstLine, string $output, array $runs): self
    {
        [$file, $line] = self::where($thrown, $root, $firstLine);

        return new self(
            null,
            $output,
            ['class' => $thrown::class, 'message' => $thrown->getMessage(), 'file' => $file, 'line' => $line],
            $runs,
            1,
        );
    }

    /** @param string $root the project's folder, its real path: the runs' files are given relative to it */
    public function json(string $root): string
    {
        return json_encode(
            [
                'html' => $this->html,
                'output' => $this->output,
                'thrown' => $this->thrown,
                'runs' => array_map(
                    static fn (array $run): array => [
                        ...$run,
                        'file' => self::relative($run['file'], $root),
                        'pipelineFile' => self::relative($run['pipelineFile'], $root),
                    ],
                    $this->runs,
                ),
                'exit' => $this->exit,
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        );
    }

    /** The exit code the shell ends with. */
    public function exit(): int
    {
        return $this->exit;
    }

    /**
     * Where it was thrown: in the code itself, or by PsySH reading it, `scratch` and the code's line;
     * elsewhere its file, relative to the project when it is in it.
     *
     * @return array{string, int}
     */
    private static function where(Throwable $thrown, string $root, int $firstLine): array
    {
        $file = $thrown->getFile();
        if (str_contains($file, "eval()'d code")) {
            return [self::CODE, max(1, $thrown->getLine() - $firstLine + 1)];
        }
        $psysh = dirname((string) new ReflectionClass(PsySH::class)->getFileName());
        if ($thrown instanceof PsyException || str_starts_with($file, "$psysh/")) {
            // a parse error names the line of the code it was found on
            $line = preg_match('/ on line (\d+)$/', $thrown->getMessage(), $match) === 1 ? (int) $match[1] : 1;

            return [self::CODE, $line];
        }

        return [self::relative($file, $root), $thrown->getLine()];
    }

    private static function relative(string $file, string $root): string
    {
        return str_starts_with($file, "$root/") ? substr($file, strlen("$root/")) : $file;
    }
}
