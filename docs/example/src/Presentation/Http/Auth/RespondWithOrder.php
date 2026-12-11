<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Auth;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Respond;

/** 200: the order, the member's. */
final readonly class RespondWithOrder
{
    public function __construct(private Respond $respond)
    {
    }

    /** @param Authenticated<Member, array{id: int}> $order */
    public function __invoke(Authenticated $order): ResponseInterface
    {
        return $this->respond->text(200, "Order {$order->params['id']}, {$order->user->name}'s.");
    }
}
