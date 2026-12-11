<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Ask;
use Symfony\Component\Console\Attribute\AskChoice;

final readonly class Booking
{
    /** @param list<string> $extras */
    public function __construct(
        #[Argument('Who stays')] #[Ask('Who stays?')] public string $guest,
        #[Argument('How many nights')] #[Ask('How many nights?')] public int $nights,
        #[Argument('The room')] #[AskChoice('Which room?')] public Size $room,
        #[Argument('The door code')] #[Ask('The door code?', hidden: true)] public string $code,
        #[Argument('Anything more')] #[Ask('Anything more? (empty: done)')] public array $extras = [],
    ) {
    }
}
