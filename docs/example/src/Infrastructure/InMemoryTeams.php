<?php

declare(strict_types=1);

namespace Example\Infrastructure;

use Example\Domain\Team;
use Example\Domain\TeamNotFound;
use Example\Domain\Teams;

/** Teams kept in memory, those given to begin with. */
final class InMemoryTeams implements Teams
{
    /** @var array<int, Team> by number */
    private array $teams = [];

    /** @param list<Team> $teams */
    public function __construct(array $teams = [])
    {
        foreach ($teams as $team) {
            $this->save($team);
        }
    }

    public function find(int $id): Team|TeamNotFound
    {
        return $this->teams[$id] ?? new TeamNotFound($id);
    }

    public function save(Team $team): void
    {
        $this->teams[$team->id] = $team;
    }
}
