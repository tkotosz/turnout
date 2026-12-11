<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Auth;

use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Auth\NotAllowed;

/** Authorization, a step of the application's too: the order has to be the member's. */
final readonly class OwnOrder
{
    /**
     * @param Authenticated<Member, array{id: int}> $request
     * @return Authenticated<Member, array{id: int}>|NotAllowed
     */
    public function __invoke(Authenticated $request): Authenticated|NotAllowed
    {
        return in_array($request->params['id'], $request->user->orders, true)
            ? $request
            : new NotAllowed('This order is not yours.');
    }
}
