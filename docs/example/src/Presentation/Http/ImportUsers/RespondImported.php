<?php

declare(strict_types=1);

namespace Example\Presentation\Http\ImportUsers;

use Example\Domain\User;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 201: the users imported, by name. */
final readonly class RespondImported
{
    public function __construct(private Respond $respond)
    {
    }

    /** @param list<User> $users */
    public function __invoke(array $users): ResponseInterface
    {
        $names = array_map(static fn (User $user): string => $user->name, $users);

        return $this->respond->json(201, ['imported' => $names]);
    }
}
