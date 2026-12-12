<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Ask;
use Symfony\Component\Console\Attribute\AskChoice;

/** An argument with two questions: refused. */
final readonly class BothQuestions
{
    public function __construct(
        #[Argument] #[Ask('Which?')] #[AskChoice('Which?', choices: ['a', 'b'])] public string $which,
    ) {
    }
}
