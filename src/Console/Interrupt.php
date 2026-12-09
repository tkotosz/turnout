<?php

declare(strict_types=1);

namespace Turnout\Console;

/**
 * Whether Ctrl+C was pressed during a command's run: pressed by the command (`PipelineCommand`),
 * read by its answers (`StopOnInterrupt`) and its `Terminal`.
 */
final class Interrupt
{
    private bool $pressed = false;

    public function press(): void
    {
        $this->pressed = true;
    }

    public function pressed(): bool
    {
        return $this->pressed;
    }
}
