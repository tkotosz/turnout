<?php

declare(strict_types=1);

namespace Example\Presentation\Http\JoinTeam;

use Example\Application\JoinTeam\Data\NewMember;
use Example\Application\JoinTeam\JoinTeam;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** POST /teams/{team}/members: the request read into a NewMember, 201; not one, 422; unreadable, 400; no such team, 404; in it already, 409. */
final readonly class JoinTeamEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Join a team endpoint')
            ->pipe(Route::post('/teams/{team:int}/members'))
            ->pipe(MapRequest::to(NewMember::class))
            ->pipe(JoinTeam::class)
            ->pipe(RespondJoined::class)
            ->pipeError(AnswerNoSuchTeam::class)
            ->pipeError(AnswerAlreadyMember::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
