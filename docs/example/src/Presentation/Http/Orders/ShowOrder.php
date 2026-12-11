<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Orders;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;

/** 200: the order the path names, its parameters typed as the route's pattern says. */
final readonly class ShowOrder
{
    public function __construct(private Respond $respond)
    {
    }

    /** @param Matched<array{name: non-empty-string, id: int}> $matched */
    public function __invoke(Matched $matched): ResponseInterface
    {
        return $this->respond->json(200, ['user' => $matched->params['name'], 'order' => $matched->params['id']]);
    }
}
