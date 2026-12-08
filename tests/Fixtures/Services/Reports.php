<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Services;

/** Needs what needs a definition: the chain of an error. */
final readonly class Reports
{
    public function __construct(public Database $database)
    {
    }
}
