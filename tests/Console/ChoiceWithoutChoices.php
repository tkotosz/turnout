<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AskChoice;

final readonly class ChoiceWithoutChoices
{
    public function __construct(#[Argument] #[AskChoice('Which one?')] public string $one)
    {
    }
}
