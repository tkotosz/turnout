<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Behat;

use Behat\Behat\Context\Context;
use Behat\Step\When;

/** A step of a second suite: a try runs in the suite defining all its steps. */
final class MemberContext implements Context
{
    #[When(':name joins')]
    public function joins(string $name): void
    {
    }
}
