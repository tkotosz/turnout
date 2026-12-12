<?php

declare(strict_types=1);

namespace Turnout\Tests\Trace;

use Throwable;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\Observer;

/** An observer keeping what broke: the step's name and the exception's message. */
final class RecordingObserver implements Observer
{
    /** @var list<string> */
    public array $failed = [];

    public function started(StepDescription $step, mixed $input): void
    {
    }

    public function gave(StepDescription $step, mixed $output): void
    {
    }

    public function failed(StepDescription $step, Throwable $exception): void
    {
        $this->failed[] = "$step->name: {$exception->getMessage()}";
    }
}
