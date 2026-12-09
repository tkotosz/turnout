<?php

declare(strict_types=1);

namespace Turnout\Console;

use Turnout\Pipeline\Answers;
use Turnout\Pipeline\Effect;
use Turnout\Pipeline\Report;
use Turnout\Pipeline\Stop;

/**
 * A command's answers, and Ctrl+C. Once it was pressed, every report a step yields is answered
 * `Stop`, after the command's own answer for it ran (a line of a log is still written): a step that
 * can stop early closes what it opened and gives its value. Questions go to the command's answers
 * as before (the `Terminal` no longer asks them).
 */
final readonly class StopOnInterrupt implements Answers
{
    public function __construct(private Answers $answers, private Interrupt $interrupt)
    {
    }

    /**
     * @template T
     * @param Effect<T> $effect
     * @return T|null
     */
    public function answer(Effect $effect): mixed
    {
        $answer = $this->answers->answer($effect);
        if ($effect instanceof Report && $this->interrupt->pressed()) {
            $answer = new Stop();
        }

        /** @var T|null $answer a report is an Effect<Stop>, so T is Stop when it is one */
        return $answer;
    }
}
