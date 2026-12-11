<?php

declare(strict_types=1);

namespace Turnout\Console;

use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;
use Turnout\Pipeline\Progress;

/**
 * A command's progress reports drawn as a progress bar on the error output (Symfony's ProgressBar,
 * which limits its own redraws): one bar at a time, its label as the message, finished when a
 * report says it is done. A bar left unfinished (the step stopped early) is cleared when the run
 * ends.
 */
final class ProgressBars
{
    private ?ProgressBar $bar = null;

    public function __construct(private readonly OutputInterface $output)
    {
    }

    public function draw(Progress $progress): null
    {
        if ($this->bar === null) {
            $this->bar = new ProgressBar($this->output, $progress->total ?? 0);
            if ($progress->label !== null) {
                $this->bar->setFormat(
                    ' %message% ' . ($progress->total === null ? '%current%' : '%current%/%max% [%bar%] %percent:3s%%'),
                );
                $this->bar->setMessage($progress->label);
            }
            $this->bar->start();
        }
        $this->bar->setProgress($progress->done);
        if ($progress->total !== null && $progress->done >= $progress->total) {
            $this->bar->finish();
            $this->output->writeln('');
            $this->bar = null;
        }

        return null;
    }

    /** The run ended: a bar still drawn is cleared. */
    public function end(): void
    {
        $this->bar?->clear();
        $this->bar = null;
    }
}
