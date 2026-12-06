<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

final class Found
{
    public function __invoke(User $user): Response
    {
        return new Response(200, "$user->name <$user->email>");
    }
}
