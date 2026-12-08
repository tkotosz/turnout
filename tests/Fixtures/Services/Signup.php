<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Services;

/** Takes an interface: built once the interface has a definition. */
final readonly class Signup
{
    public function __construct(public Mailer $mailer, public ?Clock $clock = null)
    {
    }
}
