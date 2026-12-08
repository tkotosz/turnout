<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Input;

/** A row of a list sent. */
final readonly class Row
{
    /**
     * @param non-empty-string $name
     * @param positive-int $quantity
     */
    public function __construct(public string $name, public int $quantity = 1)
    {
    }
}
