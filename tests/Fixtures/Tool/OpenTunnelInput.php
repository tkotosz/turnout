<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Tool;

use Symfony\Component\Console\Attribute\Argument;

final readonly class OpenTunnelInput
{
    public function __construct(#[Argument('The environment')] public string $environment)
    {
    }
}
