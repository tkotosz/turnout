<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Tool;

use Turnout\Console\Command;
use Turnout\Console\Guard;
use Turnout\Console\Outcome;

/**
 * The tool's guard: with TOOL_ALLOW set (`read,tunnel`), a command of another kind is refused,
 * exit code 4.
 */
final readonly class AllowedKinds implements Guard
{
    public const int REFUSED = 4;

    public function refuse(Command $command, object $input): ?Outcome
    {
        $allow = getenv('TOOL_ALLOW');
        if (!is_string($allow) || $allow === '') {
            return null;
        }
        $allowed = array_map(trim(...), explode(',', $allow));
        foreach (Kind::cases() as $kind) {
            if ($command->has($kind) && !in_array($kind->value, $allowed, true)) {
                return Outcome::failure("$command->name is a $kind->value command; TOOL_ALLOW allows $allow")
                    ->exitingWith(self::REFUSED);
            }
        }

        return null;
    }
}
