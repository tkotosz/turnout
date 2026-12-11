<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Auth;

use Example\Application\GetMyOrder\Data\MyOrder;
use Turnout\Http\Auth\Authenticated;

/** The use case's command: who is asking, and for which order. */
final readonly class ToMyOrder
{
    /** @param Authenticated<string, array{id: int}> $request */
    public function __invoke(Authenticated $request): MyOrder
    {
        return new MyOrder($request->user, $request->params['id']);
    }
}
