<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Effects;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

final readonly class DeleteInput
{
    public function __construct(
        #[Argument('The names to delete')] public string $names,
        #[Option('Delete without asking', shortcut: 'y')] public bool $yes = false,
    ) {
    }
}
