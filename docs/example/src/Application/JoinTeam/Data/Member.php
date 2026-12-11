<?php

declare(strict_types=1);

namespace Example\Application\JoinTeam\Data;

/** A member of a team. */
final readonly class Member
{
    public function __construct(public int $team, public string $email)
    {
    }
}
