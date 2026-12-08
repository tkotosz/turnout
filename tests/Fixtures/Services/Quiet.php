<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Services;

/** Takes a mailer if there is one, null otherwise. */
final readonly class Quiet
{
    public function __construct(public ?Mailer $mailer)
    {
    }
}
