<?php

declare(strict_types=1);

namespace Turnout\Console;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\BrokenPipe;

/**
 * The last handler of a console command: something broke (an exception became a BrokenPipe), and
 * the command fails (exit code 1) saying where and what: the one typing the command runs the
 * application, and is told what an HTTP client is not.
 */
final readonly class SomethingBroke
{
    #[NoThrow]
    public function __invoke(BrokenPipe $broken): Outcome
    {
        $step = $broken->name ?? substr((string) strrchr('\\' . $broken->step, '\\'), 1);

        $what = "Something broke in $step: {$broken->exception->getMessage()}";

        return $broken->hint === null ? Outcome::failure($what) : Outcome::failure($what, ucfirst($broken->hint) . '.');
    }

    /** its title, for people reading the flow */
    public function __toString(): string
    {
        return 'Something broke';
    }
}
