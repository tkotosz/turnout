<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Orders;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 201: how many rows were added. */
final readonly class RespondRowsAdded
{
    public function __construct(private Respond $respond)
    {
    }

    /** @param list<OrderRow> $rows */
    public function __invoke(array $rows): ResponseInterface
    {
        return $this->respond->json(201, ['rows' => count($rows)]);
    }
}
