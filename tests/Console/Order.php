<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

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
