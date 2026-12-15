<?php

declare(strict_types=1);

namespace Turnout\Trace;

use Throwable;
use Turnout\Pipeline\Answers;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\ObservesRuns;
use Turnout\Pipeline\Pipeline;

/**
 * A run as the observers that observe runs (the library's `ObservesRuns`) are told of it:
 * `runStarted()` before it, `runEnded()` after it, once each. An observer that does not observe
 * runs is told nothing more than its stages; `Observers` tells those of its observers that do.
 *
 * Every way the framework runs a pipeline goes through here once: `Traces::run()` for a run it
 * records (its id, and whether its file was kept), `run()` for one nothing records (a request or
 * a command when no `Traces` is defined).
 */
final readonly class ObservedRun
{
    private function __construct(private ?ObservesRuns $observer)
    {
    }

    /**
     * Runs the pipeline on the input, as `$pipeline->run()` does, telling the observer of the run as
     * a whole too: a run nothing records, so it has no id and nothing is kept.
     *
     * @template TIn
     * @template TOut
     * @template TErr of DomainError
     * @param Pipeline<TIn, TOut, TErr> $pipeline
     * @param TIn $input
     * @param Answers|null $answers answer the effects the steps yield (progress, questions)
     * @return TOut|TErr
     */
    public static function run(
        string $name,
        Pipeline $pipeline,
        mixed $input,
        ?Observer $observer = null,
        ?Answers $answers = null,
    ): mixed {
        $run = self::started($observer, $name, null);
        try {
            $result = $pipeline->run($input, $observer, $answers);
        } catch (Throwable $exception) {
            $run->thrown(false);
            throw $exception;
        }
        $run->ended($result, false);

        return $result;
    }

    /**
     * The run started: the observer told, when it observes runs.
     *
     * @param string $name the run's name: the one its trace is kept under (the pipeline's)
     * @param string|null $runId its id when it is recorded, null otherwise
     */
    public static function started(?Observer $observer, string $name, ?string $runId): self
    {
        $runs = $observer instanceof ObservesRuns ? $observer : null;
        $runs?->runStarted($name, $runId);

        return new self($runs);
    }

    /**
     * The run ended with its result: a value, a domain error, or a BrokenPipe (a stage threw).
     *
     * @param bool $kept whether its trace was kept
     */
    public function ended(mixed $result, bool $kept): void
    {
        $this->observer?->runEnded(self::outcome($result), $kept);
    }

    /**
     * An exception left the run.
     *
     * @param bool $kept whether its trace was kept
     */
    public function thrown(bool $kept): void
    {
        $this->observer?->runEnded('thrown', $kept);
    }

    /** @return 'value'|'error'|'broken' */
    private static function outcome(mixed $result): string
    {
        return match (true) {
            $result instanceof BrokenPipe => 'broken',
            $result instanceof DomainError => 'error',
            default => 'value',
        };
    }
}
