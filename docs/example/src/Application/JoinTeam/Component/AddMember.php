<?php

declare(strict_types=1);

namespace Example\Application\JoinTeam\Component;

use Example\Application\JoinTeam\Data\Member;
use Example\Application\JoinTeam\Data\NewMember;
use Example\Domain\AlreadyMember;
use Example\Domain\Team;
use Example\Domain\TeamNotFound;
use Example\Domain\Teams;

/** Adds the member to the team: no such team, or the email address in it already, and nothing changes. */
final readonly class AddMember
{
    public function __construct(private Teams $teams)
    {
    }

    public function __invoke(NewMember $new): Member|TeamNotFound|AlreadyMember
    {
        $team = $this->teams->find($new->team);
        if (!$team instanceof Team) {
            return $team;
        }
        if (in_array($new->email, $team->members, true)) {
            return new AlreadyMember($new->email);
        }
        $this->teams->save($team->with($new->email));

        return new Member($team->id, $new->email);
    }
}
