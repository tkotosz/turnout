<?php

declare(strict_types=1);

namespace Turnout\Console;

/** How a message of an `Outcome` is written. */
enum Tone: string
{
    /** plain lines, on the output: what the command gives (a list, a value) */
    case Text = 'text';
    /** an `[OK]` block, on the output */
    case Success = 'success';
    /** a `[NOTE]` block, on the error output: about the run, not what it gives (a summary) */
    case Note = 'note';
    /** a `[WARNING]` block, on the error output */
    case Warning = 'warning';
    /** an `[ERROR]` block, on the error output */
    case Error = 'error';
}
