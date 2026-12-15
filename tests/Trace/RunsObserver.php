<?php

declare(strict_types=1);

namespace Turnout\Tests\Trace;

use Throwable;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\ObservesRuns;

/**
 * An observer of runs keeping what it was told of them, a line each: `started Hello API
 * <id>` (`unrecorded` for no id), `ended value kept` (`not kept`).
 */
final class RunsObserver implements ObservesRuns
{
    /** @var list<string> */
    public array $told = [];

    public function runStarted(string $name, ?string $runId): void
    {
        $this->told[] = "started $name " . ($runId ?? 'unrecorded');
    }

    public function runEnded(string $outcome, bool $kept): void
    {
        $this->told[] = "ended $outcome " . ($kept ? 'kept' : 'not kept');
    }

    public function started(StepDescription $step, mixed $input): void
    {
    }

    public function gave(StepDescription $step, mixed $output): void
    {
    }

    public function failed(StepDescription $step, Throwable $exception): void
    {
    }
}
