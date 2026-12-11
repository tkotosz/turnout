<?php

declare(strict_types=1);

namespace Example\Application\JoinTeam\Data;

/** Someone joining a team: the team from the route, the rest from the body. */
final readonly class NewMember
{
    /**
     * @param non-empty-string $email
     * @param int<1, 120> $age
     */
    public function __construct(public int $team, public string $email, public string $password, public int $age)
    {
    }
}
