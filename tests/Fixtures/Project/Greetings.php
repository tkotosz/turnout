<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Project;

use RuntimeException;
use Turnout\Console\Outcome;

/** The greeting, as many times as asked, in the words the salutation has. */
final readonly class Greetings
{
    public function __construct(private Salutation $salutation)
    {
    }

    public function __invoke(GreetInput $input): Outcome|TooFew
    {
        if ($input->times < 1) {
            return new TooFew($input->times);
        }
        if ($input->name === 'nobody') {
            throw new RuntimeException('nobody is there');
        }
        $line = "{$this->salutation->word}, {$input->name}!";

        return Outcome::text(...array_fill(0, $input->times, $input->loud ? strtoupper($line) : $line));
    }
}
