<?php

declare(strict_types=1);

namespace Example\Presentation\Http\GetUser;

use Example\Domain\User;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 200: the user. */
final readonly class RespondWithUser
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(User $user): ResponseInterface
    {
        return $this->respond->json(200, ['name' => $user->name, 'email' => $user->email]);
    }
}
