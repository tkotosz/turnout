<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Project;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;

/** The greeting for the name the route matched. */
final readonly class Greet
{
    public function __construct(private Salutation $salutation, private Respond $respond = new Respond())
    {
    }

    /** @param Matched<array{name: string}> $matched */
    public function __invoke(Matched $matched): ResponseInterface
    {
        return $this->respond->text(200, "{$this->salutation->word}, {$matched->params['name']}!");
    }
}
