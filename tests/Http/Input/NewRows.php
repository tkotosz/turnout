<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Input;

use CuyZ\Valinor\Mapper\Http\FromBody;

/** Rows added to an order: its number from the route, the rows the whole body, a JSON list. */
final readonly class NewRows
{
    /** @param list<Row> $rows */
    public function __construct(public int $order, #[FromBody(asRoot: true)] public array $rows)
    {
    }
}
