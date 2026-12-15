<?php

declare(strict_types=1);

namespace Turnout\Log;

use Psr\Log\LoggerInterface;
use Throwable;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\ObservesRuns;

/**
 * Something broke, logged: a step that threw is an error in the log, with the step, where it is
 * written, the exception, and the id of the run it broke in (`runId`, null when the run is not
 * recorded). The kernel adds it when the services define a `LoggerInterface`. The run itself,
 * when kept, is in the traces, at the same time: its id names the file.
 *
 * The id is in the message too, for a logger writing only the message (`StreamLogger`):
 * `Something broke in Save the user (run 20261215-093000-123456-a1b2): …`.
 */
final class LogFailures implements ObservesRuns
{
    /** @var list<?string> the ids of the runs going on, the innermost last (a run may run another) */
    private array $runs = [];

    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function runStarted(string $name, ?string $runId): void
    {
        $this->runs[] = $runId;
    }

    public function runEnded(string $outcome, bool $kept): void
    {
        array_pop($this->runs);
    }

    public function started(StepDescription $step, mixed $input): void
    {
    }

    public function gave(StepDescription $step, mixed $output): void
    {
    }

    public function failed(StepDescription $step, Throwable $exception): void
    {
        $runId = $this->runs === [] ? null : $this->runs[array_key_last($this->runs)];
        $this->logger->error(
            $runId === null
                ? 'Something broke in {step}: {message}'
                : 'Something broke in {step} (run {runId}): {message}',
            [
                'step' => $step->name ?? $step->label,
                'message' => $exception->getMessage(),
                'file' => $step->file === null ? null : "$step->file:$step->line",
                'runId' => $runId,
                'exception' => $exception,
            ],
        );
    }
}
