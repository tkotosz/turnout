<?php

declare(strict_types=1);

namespace Turnout\Trace;

use Throwable;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\Effect;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\ObservesEffects;
use Turnout\Pipeline\ObservesRuns;

/**
 * Several observers told about a run as one (a run takes one): each in turn, in the order given.
 * The effects are told to those that observe effects, the run as a whole (its start and its end)
 * to those that observe runs.
 *
 *     $pipeline->run($input, new Observers($recorder, $logger));
 */
final readonly class Observers implements ObservesEffects, ObservesRuns
{
    /** @var list<Observer> */
    private array $observers;

    public function __construct(Observer ...$observers)
    {
        $this->observers = array_values($observers);
    }

    public function started(StepDescription $step, mixed $input): void
    {
        foreach ($this->observers as $observer) {
            $observer->started($step, $input);
        }
    }

    public function gave(StepDescription $step, mixed $output): void
    {
        foreach ($this->observers as $observer) {
            $observer->gave($step, $output);
        }
    }

    public function failed(StepDescription $step, Throwable $exception): void
    {
        foreach ($this->observers as $observer) {
            $observer->failed($step, $exception);
        }
    }

    /** Told to each observer that observes effects. */
    public function effect(StepDescription $step, Effect $effect, mixed $answer): void
    {
        foreach ($this->observers as $observer) {
            if ($observer instanceof ObservesEffects) {
                $observer->effect($step, $effect, $answer);
            }
        }
    }

    /** Told to each observer that observes runs. */
    public function runStarted(string $name, ?string $runId): void
    {
        foreach ($this->observers as $observer) {
            if ($observer instanceof ObservesRuns) {
                $observer->runStarted($name, $runId);
            }
        }
    }

    /** Told to each observer that observes runs. */
    public function runEnded(string $outcome, bool $kept): void
    {
        foreach ($this->observers as $observer) {
            if ($observer instanceof ObservesRuns) {
                $observer->runEnded($outcome, $kept);
            }
        }
    }
}
