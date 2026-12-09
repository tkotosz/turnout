<?php

declare(strict_types=1);

namespace Turnout\Console;

use Tkotosz\NoThrow\NoThrow;

/** A message an `Outcome` writes: its lines, in a tone. Written as they are (no markup). */
final readonly class Message
{
    /** @param list<string> $lines */
    #[NoThrow]
    public function __construct(public Tone $tone, public array $lines)
    {
    }
}
