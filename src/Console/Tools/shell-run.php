<?php

declare(strict_types=1);

use Turnout\Console\Tools\ShellRun;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;

// run() in turnout shell, loaded by the shell only: `run(Visit::class, new Visitor('ada'))` (see
// ShellRun). A project that has a function of that name keeps its own.

if (!function_exists('run')) {
    /**
     * Runs the pipeline, or the one the class makes, on the input: its value, or the domain error
     * it ends with; a line before it sums the run up.
     *
     * @param Pipeline<mixed, mixed, DomainError>|class-string $pipeline
     */
    function run(Pipeline|string $pipeline, mixed $input): mixed
    {
        return ShellRun::current()->run($pipeline, $input);
    }
}
