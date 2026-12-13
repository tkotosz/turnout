<?php

declare(strict_types=1);

namespace Turnout\Testing;

use Tkotosz\NoThrow\NoThrow;

/** What a command line gave: its exit code, its standard output and its error output, apart. */
final readonly class CommandLineResult
{
    #[NoThrow]
    public function __construct(public int $code, public string $output, public string $errors)
    {
    }
}
