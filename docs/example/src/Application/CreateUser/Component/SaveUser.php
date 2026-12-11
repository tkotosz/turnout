<?php

declare(strict_types=1);

namespace Example\Application\CreateUser\Component;

use Example\Domain\NameTaken;
use Example\Domain\User;
use Example\Domain\Users;

/** Keeps the user made of the fields checked; a name taken is not kept. */
final readonly class SaveUser
{
    public function __construct(private Users $users)
    {
    }

    /** @param array{name: string, email: string} $fields */
    public function __invoke(array $fields): User|NameTaken
    {
        return $this->users->add(new User($fields['name'], $fields['email']));
    }
}
