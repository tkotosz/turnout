<?php

declare(strict_types=1);

namespace Example\Application\JoinTeam\Component;

use Example\Application\JoinTeam\Data\Member;
use Example\Application\JoinTeam\Data\NewMember;

/** The new member, added to the team. */
final readonly class AddMember
{
    public function __invoke(NewMember $new): Member
    {
        return new Member($new->team, $new->email);
    }
}
