<?php

declare(strict_types=1);

namespace Example\Application\SignIn\Component;

use Example\Application\SignIn\Data\NameAndPassword;
use Example\Domain\Passwords;
use Example\Domain\WrongCredentials;

/** The user's name, when the password is theirs; otherwise WrongCredentials, not saying which was wrong. */
final readonly class CheckPassword
{
    public function __construct(private Passwords $passwords)
    {
    }

    public function __invoke(NameAndPassword $given): string|WrongCredentials
    {
        return $this->passwords->matches($given->name, $given->password)
            ? $given->name
            : new WrongCredentials($given->name);
    }
}
