<?php

declare(strict_types=1);

namespace Example\Domain;

/** An order, and whose it is. */
final readonly class Order
{
    /** @param list<OrderRow> $rows */
    public function __construct(public int $id, public string $owner, public string $what, public array $rows = [])
    {
    }

    /** @param list<OrderRow> $rows */
    public function withRows(array $rows): self
    {
        return new self($this->id, $this->owner, $this->what, [...$this->rows, ...$rows]);
    }
}
