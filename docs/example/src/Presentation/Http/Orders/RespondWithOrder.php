<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Orders;

use Example\Domain\Order;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 200: the order. */
final readonly class RespondWithOrder
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(Order $order): ResponseInterface
    {
        return $this->respond->json(200, ['id' => $order->id, 'owner' => $order->owner, 'what' => $order->what]);
    }
}
