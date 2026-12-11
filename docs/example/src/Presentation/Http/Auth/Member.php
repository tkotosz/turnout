<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Auth;

/** Someone with an API token, and the orders that are theirs. */
final readonly class Member
{
    /** @param list<int> $orders */
    public function __construct(public string $name, public array $orders)
    {
    }
}
