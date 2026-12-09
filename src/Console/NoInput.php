<?php

declare(strict_types=1);

namespace Turnout\Console;

use Tkotosz\NoThrow\NoThrow;

/** The input of a command taking no arguments and no options: `Pipeline::for(NoInput::class, …)`. */
final readonly class NoInput
{
    #[NoThrow]
    public function __construct()
    {
    }
}
