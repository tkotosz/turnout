<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Option;

/** An input class with a shortcut Symfony's application has: -v. */
final readonly class TakenShortcut
{
    public function __construct(#[Option('With values', shortcut: 'v')] public bool $values = false)
    {
    }
}
