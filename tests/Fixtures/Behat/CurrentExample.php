<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Behat;

/** The scenario running, as the label of the runs it keeps. */
final class CurrentExample
{
    public ?string $label = null;
}
