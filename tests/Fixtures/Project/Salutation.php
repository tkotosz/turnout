<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Project;

/** The word a greeting starts with: built by the container with its default, replaced in a test. */
final readonly class Salutation
{
    public function __construct(public string $word = 'Hello')
    {
    }
}
