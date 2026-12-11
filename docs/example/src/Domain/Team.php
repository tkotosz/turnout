<?php

declare(strict_types=1);

namespace Example\Domain;

/** A team, and the email addresses of its members. */
final readonly class Team
{
    /** @param list<string> $members */
    public function __construct(public int $id, public array $members = [])
    {
    }

    public function with(string $email): self
    {
        return new self($this->id, [...$this->members, $email]);
    }
}
