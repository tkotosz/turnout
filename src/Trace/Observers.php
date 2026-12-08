<?php

declare(strict_types=1);

namespace Turnout\Trace;

use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\Observer;

/**
 * Several observers told about a run as one (a run takes one): each in turn, in the order given.
 *
 *     $pipeline->run($input, new Observers($recorder, $logger));
 */
final readonly class Observers implements Observer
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

    public function failed(StepDescription $step, \Throwable $exception): void
    {
        foreach ($this->observers as $observer) {
            $observer->failed($step, $exception);
        }
    }
}
