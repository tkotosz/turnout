<?php

declare(strict_types=1);

namespace Example\Presentation\Http\JoinTeam;

use Example\Application\JoinTeam\Data\Member;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 201: the member added. */
final readonly class RespondJoined
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(Member $member): ResponseInterface
    {
        return $this->respond->json(201, ['team' => $member->team, 'email' => $member->email]);
    }
}
