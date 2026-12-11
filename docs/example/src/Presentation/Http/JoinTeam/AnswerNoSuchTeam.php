<?php

declare(strict_types=1);

namespace Example\Presentation\Http\JoinTeam;

use Example\Domain\TeamNotFound;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 404: the team a route names is not kept. */
final readonly class AnswerNoSuchTeam
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(TeamNotFound $e): ResponseInterface
    {
        return $this->respond->problem(404, 'No such team', "There is no team $e->id.");
    }
}
