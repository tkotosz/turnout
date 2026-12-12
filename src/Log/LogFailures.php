<?php

declare(strict_types=1);

namespace Turnout\Log;

use Psr\Log\LoggerInterface;
use Throwable;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\Observer;

/**
 * Something broke, logged: a step that threw is an error in the log, with the step, where it is
 * written, and the exception. The kernel adds it when the services define a `LoggerInterface`.
 * The run itself, when kept, is in the traces, at the same time.
 */
final readonly class LogFailures implements Observer
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function started(StepDescription $step, mixed $input): void
    {
    }

    public function gave(StepDescription $step, mixed $output): void
    {
    }

    public function failed(StepDescription $step, Throwable $exception): void
    {
        $this->logger->error('Something broke in {step}: {message}', [
            'step' => $step->name ?? $step->label,
            'message' => $exception->getMessage(),
            'file' => $step->file === null ? null : "$step->file:$step->line",
            'exception' => $exception,
        ]);
    }
}
