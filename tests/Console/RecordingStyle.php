<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

/** A console style that keeps each question asked and gives the answers set, in turn: no terminal. */
final class RecordingStyle extends SymfonyStyle
{
    /** @var list<Question> */
    public array $asked = [];

    /** @param list<mixed> $answers */
    public function __construct(private array $answers)
    {
        parent::__construct(new ArrayInput([]), new NullOutput());
    }

    public function askQuestion(Question $question): mixed
    {
        $this->asked[] = $question;

        return array_shift($this->answers);
    }

    /** Questions are asked on the error output: recorded the same. */
    public function getErrorStyle(): self
    {
        return $this;
    }
}
