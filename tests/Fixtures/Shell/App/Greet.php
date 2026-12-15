<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

/** A greeting, in words. */
final readonly class Greet
{
    public function __invoke(Greeting $greeting): string
    {
        return "Hello, {$greeting->name}: visit {$greeting->visits}.";
    }
}
