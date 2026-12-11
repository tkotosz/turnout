<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Effects;

use Symfony\Component\Console\Attribute\Argument;

final readonly class DeleteInput
{
    public function __construct(#[Argument('The names to delete')] public string $names)
    {
    }
}
