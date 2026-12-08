<?php

declare(strict_types=1);

namespace Turnout\Trace;

use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Trace\Recorder;

/**
 * Runs pipelines recording each run with the library's Recorder, and keeps the traces (its
 * `turnout.trace/1` documents) as JSON files in a folder, one folder per pipeline: every run, or
 * only failures; at most a number of files per pipeline, the oldest removed first. The viewer
 * replays them (`turnout view --traces <folder>`, or the viewer started on the folder).
 *
 * @phpstan-import-type Trace from Recorder
 * @phpstan-type Run array{id: string, version: string, label: ?string, at: string, ms: float, outcome: 'value'|'error'|'thrown', failed: bool, result: array<string, mixed>}
 */
final readonly class Traces
{
    public function __construct(
        private string $folder,
        private Keep $keep = Keep::Failures,
        private bool $values = false,
        private int $most = 200,
    ) {
    }

    /**
     * Runs the pipeline on the input, as `$pipeline($input)` does, and keeps the trace. An
     * exception leaving the run is recorded, then thrown on. The label tells the run apart in the
     * viewer's list (`GET /users/{name}`): the application chooses what it may show; given as a
     * function, it is asked once the run has ended (what the run went through decides it).
     *
     * @template TIn
     * @template TOut
     * @template TErr of DomainError
     * @param Pipeline<TIn, TOut, TErr> $pipeline
     * @param TIn $input
     * @param string|(\Closure(): ?string)|null $label
     * @param Observer|null $observer told about the run too, beside the recorder
     * @return TOut|TErr
     */
    public function run(string $name, Pipeline $pipeline, mixed $input, string|\Closure|null $label = null, ?Observer $observer = null): mixed
    {
        $recorder = new Recorder($pipeline, $this->values);
        try {
            $result = $pipeline->run($input, $observer === null ? $recorder : new Observers($recorder, $observer));
        } catch (\Throwable $exception) {
            $this->keep($name, $recorder->thrown($input, $exception, $label instanceof \Closure ? $label() : $label));
            throw $exception;
        }
        $this->keep($name, $recorder->trace($input, $result, $label instanceof \Closure ? $label() : $label));

        return $result;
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
                $runs[] = ['id' => $trace['id'], 'version' => $trace['version'], 'label' => $trace['label'] ?? null, 'at' => $trace['at'], 'ms' => $trace['ms'], 'outcome' => $trace['outcome'], 'failed' => $trace['failed'], 'result' => $trace['result']];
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

        return self::read($this->folderOf($name) . "/$id.json");
    }

    /** @param Trace $trace */
    private function keep(string $name, array $trace): void
    {
        if ($this->keep === Keep::Failures && !$trace['failed']) {
            return;
        }
        $folder = $this->folderOf($name);
        if (!is_dir($folder) && !mkdir($folder, 0o777, true) && !is_dir($folder)) {
            return;
        }
        file_put_contents("$folder/{$trace['id']}.json", json_encode($trace, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE));
        $this->prune($folder);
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
