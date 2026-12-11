<?php

declare(strict_types=1);

namespace Example\Domain;

/** Where teams are kept. */
interface Teams
{
    public function find(int $id): Team|TeamNotFound;

    public function save(Team $team): void;
}
