<?php

declare(strict_types=1);

namespace Example\Application\SignIn;

use Example\Application\SignIn\Component\CheckPassword;
use Example\Application\SignIn\Data\NameAndPassword;
use Example\Domain\WrongCredentials;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** Someone signs in: the name of the user, or WrongCredentials. */
final readonly class SignIn
{
    /** @return Pipeline<NameAndPassword, string, WrongCredentials|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NameAndPassword::class, 'Sign in')
            ->pipe(CheckPassword::class);
    }
}
