<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

/** Notes a sign-up with an email already taken: a dead end, the error goes on unchanged. */
final class LogConflict
{
    /** @var list<string> */
    public array $notes = [];

    public function __invoke(UserAlreadyExists $e): void
    {
        $this->notes[] = "sign-up with $e->email, already taken";
    }
}
