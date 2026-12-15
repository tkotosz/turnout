<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

/** A name not taken, answered with regrets. */
final readonly class Regret
{
    public function __invoke(InvalidName $error): string
    {
        return "Sorry, {$error->name}.";
    }
}
