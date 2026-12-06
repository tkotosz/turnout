<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

final class Found
{
    #[NoThrow]
    public function __invoke(User $user): Response
    {
        return new Response(200, "$user->name <$user->email>");
    }
}
