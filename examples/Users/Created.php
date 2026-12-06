<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

final class Created
{
    public function __invoke(User $user): Response
    {
        return new Response(201, "created $user->name");
    }
}
