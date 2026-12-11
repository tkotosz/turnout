<?php

declare(strict_types=1);

namespace Example\Presentation\Http\AddRows;

use Example\Domain\Order;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 201: the order, and how many rows it has now. */
final readonly class RespondRowsAdded
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(Order $order): ResponseInterface
    {
        return $this->respond->json(201, ['order' => $order->id, 'rows' => count($order->rows)]);
    }
}
