<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

// Input classes for InputClassTest: one a command line gives, and some it cannot.

enum Size: string
{
    case Small = 's';
    case Large = 'l';
}

final readonly class Order
{
    /** @param list<string> $extras */
    public function __construct(
        #[Argument('What to order')] public string $item,
        #[Argument('How many')] public int $quantity = 1,
        #[Option('Its size')] public ?Size $size = null,
        #[Option('Leave it at the door', shortcut: 'd')] public bool $atTheDoor = false,
        #[Option('Something more, again for each', name: 'with')] public array $extras = [],
    ) {
    }
}

final readonly class Unmarked
{
    public function __construct(public string $item)
    {
    }
}

final readonly class FlagArgument
{
    public function __construct(#[Argument] public bool $quick)
    {
    }
}

final readonly class OptionWithoutDefault
{
    public function __construct(#[Option] public string $size)
    {
    }
}

final readonly class Union
{
    public function __construct(#[Argument] public int|string $id)
    {
    }
}
