<?php

declare(strict_types=1);

namespace Turnout\Trace;

use Throwable;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\Effect;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\ObservesEffects;

/**
 * Several observers told about a run as one (a run takes one): each in turn, in the order given.
 *
 *     $pipeline->run($input, new Observers($recorder, $logger));
 */
final readonly class Observers implements ObservesEffects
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
}
