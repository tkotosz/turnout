<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Hello;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;

/** Greets the name the route read from the path. */
final readonly class SayHello
{
    public function __construct(private Respond $respond)
    {
    }

    /** @param Matched<array{name: non-empty-string}> $matched */
    public function __invoke(Matched $matched): ResponseInterface
    {
        return $this->respond->text(200, "Hello, {$matched->params['name']}!");
    }
}
