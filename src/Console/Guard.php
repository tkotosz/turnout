<?php

declare(strict_types=1);

namespace Turnout\Console;

/**
 * Decides, before any command runs, whether it may: one place for a rule every command follows
 * (an application refusing the kinds of commands an agent is not allowed, a command needing a
 * login). The services name it (`Guard::class => AllowedKinds::class`); every command of the
 * application asks it, on the input already read. Its outcome, when it refuses, is written as any
 * outcome, and its code is the exit code: the command's pipeline never runs, and no run is kept.
 * An application needing several rules composes them in its guard.
 */
interface Guard
{
    /**
     * The outcome refusing the command, or null to run it.
     *
     * @param Command $command its name, description and tags
     * @param object $input what was typed, read into the command's input class
     */
    public function refuse(Command $command, object $input): ?Outcome;
}
