<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

/** A name of letters only. */
final readonly class CheckName
{
    public function __invoke(Visitor $visitor): Visitor|InvalidName
    {
        return preg_match('/^\p{L}+$/u', $visitor->name) === 1 ? $visitor : new InvalidName($visitor->name);
    }
}
