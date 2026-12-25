<?php

declare(strict_types=1);

namespace Turnout\Trace;

use Closure;
use Throwable;
use Turnout\Pipeline\Answers;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Export\PipelineExport;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Trace\Recorder;

/**
 * Runs pipelines recording each run with the library's Recorder, and keeps the traces (its
 * `turnout.trace/1` documents) as JSON files in a folder, one folder per pipeline: every run, or
 * only failures; at most a number of files per pipeline, the oldest removed first. Beside them,
 * in `_pipelines/`, the document of each version of a pipeline a kept run ran on
 * (`turnout.pipeline/1`), written once: every run kept has its board. The viewer replays them
 * (the viewer started on the folder, or `turnout view --traces <folder>`).
 *
 * Values are kept only when asked for (`values: true`): requests and responses as data (method,
 * path, headers, body: see HttpMessages), and anything named like a secret as `***` (the
 * library's `Recorder::SECRETS`, or the words given). The pipeline's documents give where its
 * steps are written relative to the project's root (`root`), never from the machine's, and so do
 * the runs where an exception was thrown (with no root, both give the files' names only).
 *
 * An observer given to a run that observes runs (`ObservesRuns`) is told of the run as a whole:
 * its name and id when it starts, how it ended and whether its file was kept when it ends.
 *
 * @phpstan-import-type Trace from Recorder
 * @phpstan-type Run array{
 *     id: string,
 *     version: string,
 *     label: ?string,
 *     at: string,
 *     ms: float,
 *     outcome: 'value'|'error'|'thrown',
 *     failed: bool,
 *     result: array<string, mixed>,
 * }
 */
final readonly class Traces
{
    /** the folder of the pipelines' documents, beside the runs' */
    private const string DOCUMENTS = '_pipelines';

    /**
     * @param string|null $root the project's folder: the documents give files relative to it
     * @param list<string> $secrets words of names whose values are kept as `***`
     * @param (Closure(): ?string)|null $label the label of a run that brings none of its own (none
     *                                         given, or its function gave null), asked once the
     *                                         run has ended: what the code around the runs knows
     *                                         and they do not (the test scenario running them)
     */
    public function __construct(
        private string $folder,
        private Keep $keep = Keep::Failures,
        private bool $values = false,
        private int $most = 200,
        private ?string $root = null,
        private array $secrets = Recorder::SECRETS,
        private ?Closure $label = null,
    ) {
    }

    /**
     * Runs the pipeline on the input, as `$pipeline($input)` does, and keeps the trace. An
     * exception leaving the run is recorded, then thrown on. The label tells the run apart in the
     * viewer's list (`GET /users/{name}`): the application chooses what it may show; given as a
     * function, it is asked once the run has ended (what the run went through decides it). A run
     * with no label of its own gets the default one, when the constructor was given one.
     *
     * @template TIn
     * @template TOut
     * @template TErr of DomainError
     * @param Pipeline<TIn, TOut, TErr> $pipeline
     * @param TIn $input
     * @param string|(Closure(): ?string)|null $label
     * @param Observer|null $observer told about the run too, beside the recorder; of the run as a
     *                               whole when it observes runs (`ObservesRuns`): its name and
     *                               id, how it ended, whether it was kept
     * @param (Closure(TOut|TErr): bool)|null $keepIf asked with the run's result: false, and the
     *                                               run is not kept, whatever `Keep` says (a
     *                                               request a middleware hands on)
     * @param Answers|null $answers answer the effects the steps yield (progress, questions)
     * @return TOut|TErr
     */
    public function run(
        string $name,
        Pipeline $pipeline,
        mixed $input,
        string|Closure|null $label = null,
        ?Observer $observer = null,
        ?Closure $keepIf = null,
        ?Answers $answers = null,
    ): mixed {
        $recorder = new Recorder($pipeline, $this->values, [new HttpMessages()], $this->secrets, $this->root ?? '');
        $run = ObservedRun::started($observer, $name, $recorder->id());
        try {
            $result = $pipeline->run(
                $input,
                $observer === null ? $recorder : new Observers($recorder, $observer),
                $answers,
            );
        } catch (Throwable $exception) {
            $trace = $recorder->thrown($input, $exception, $this->labelOf($label));
            $run->thrown($this->keep($name, $pipeline, $trace));
            throw $exception;
        }
        $kept = ($keepIf === null || $keepIf($result))
            && $this->keep($name, $pipeline, $recorder->trace($input, $result, $this->labelOf($label)));
        $run->ended($result, $kept);

        return $result;
    }

    /**
     * The run's label: its own (asked, when a function), else the default one.
     *
     * @param string|(Closure(): ?string)|null $label
     */
    private function labelOf(string|Closure|null $label): ?string
    {
        $own = $label instanceof Closure ? $label() : $label;

        return $own ?? ($this->label === null ? null : ($this->label)());
    }

    /** The folder the runs are kept in: for the viewer to read. */
    public function folder(): string
    {
        return $this->folder;
    }

    /**
     * The runs kept of a pipeline, newest first.
     *
     * @return list<Run>
     */
    public function runs(string $name): array
    {
        $files = glob($this->folderOf($name) . '/*.json') ?: [];
        rsort($files);
        $runs = [];
        foreach ($files as $file) {
            $trace = self::read($file);
            if ($trace !== null) {
                $runs[] = [
                    'id' => $trace['id'],
                    'version' => $trace['version'],
                    'label' => $trace['label'],
                    'at' => $trace['at'],
                    'ms' => $trace['ms'],
                    'outcome' => $trace['outcome'],
                    'failed' => $trace['failed'],
                    'result' => $trace['result'],
                ];
            }
        }

        return $runs;
    }

    /**
     * One run kept, by its id; null when there is none (or the id is not one).
     *
     * @return Trace|null
     */
    public function trace(string $name, string $id): ?array
    {
        if (preg_match('/^[0-9a-z-]+$/', $id) !== 1) {
            return null;
        }

        return self::read($this->runFile($name, $id));
    }

    /** Where a run of a pipeline is kept: its file, in the pipeline's folder. */
    public function runFile(string $name, string $id): string
    {
        return $this->folderOf($name) . "/$id.json";
    }

    /**
     * Where the document of a version of a pipeline is kept (`turnout.pipeline/1`), written with the
     * first run kept that ran on it: in `_pipelines/`, a name no pipeline's folder has (theirs are
     * letters, digits and `-`).
     */
    public function pipelineFile(string $name, string $version): string
    {
        return rtrim($this->folder, '/') . '/' . self::DOCUMENTS . '/' . basename($this->folderOf($name))
            . "-$version.json";
    }

    /**
     * The run kept, when `Keep` says so: whether its file was written.
     *
     * @param Pipeline<never, mixed, DomainError> $pipeline
     * @param Trace $trace
     */
    private function keep(string $name, Pipeline $pipeline, array $trace): bool
    {
        if ($this->keep === Keep::Failures && !$trace['failed']) {
            return false;
        }
        $folder = $this->folderOf($name);
        if (!self::folderMade($folder)) {
            return false;
        }
        if (file_put_contents($this->runFile($name, $trace['id']), self::json($trace)) === false) {
            return false;
        }
        $this->prune($folder);
        $this->keepDocument($name, $pipeline, $trace['version']);

        return true;
    }

    /**
     * The document of the version of the pipeline a run kept ran on, once (see `pipelineFile()`).
     *
     * @param Pipeline<never, mixed, DomainError> $pipeline
     */
    private function keepDocument(string $name, Pipeline $pipeline, string $version): void
    {
        $file = $this->pipelineFile($name, $version);
        if (is_file($file) || !self::folderMade(dirname($file))) {
            return;
        }
        file_put_contents($file, self::json(PipelineExport::of($pipeline->describe(), $this->root)));
    }

    /** Whether the folder is there, made when it was not. */
    private static function folderMade(string $folder): bool
    {
        return is_dir($folder) || mkdir($folder, 0o777, true) || is_dir($folder);
    }

    /** @param array<string, mixed> $document */
    private static function json(array $document): string
    {
        return (string) json_encode(
            $document,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }

    private function prune(string $folder): void
    {
        $files = glob("$folder/*.json") ?: [];
        sort($files);
        foreach (array_slice($files, 0, max(0, count($files) - $this->most)) as $old) {
            @unlink($old);
        }
    }

    private function folderOf(string $name): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');

        return rtrim($this->folder, '/') . '/' . ($slug === '' ? 'pipeline' : $slug);
    }

    /** @return Trace|null */
    private static function read(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }
        $trace = json_decode((string) file_get_contents($file), true);

        /** @var Trace|null */
        return is_array($trace) && is_string($trace['id'] ?? null) ? $trace : null;
    }
}
