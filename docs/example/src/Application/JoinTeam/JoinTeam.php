<?php

declare(strict_types=1);

namespace Example\Application\JoinTeam;

use Example\Application\JoinTeam\Component\AddMember;
use Example\Application\JoinTeam\Data\Member;
use Example\Application\JoinTeam\Data\NewMember;
use Example\Domain\AlreadyMember;
use Example\Domain\TeamNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** Someone joins a team. */
final readonly class JoinTeam
{
    /** @return Pipeline<NewMember, Member, TeamNotFound|AlreadyMember|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewMember::class, 'Join a team')
            ->pipe(AddMember::class);
    }
}
