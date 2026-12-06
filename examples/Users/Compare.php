<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** Two users side by side. */
final class Compare
{
    #[NoThrow]
    public function __invoke(User $first, User $second): Response
    {
        $same = self::domain($first) === self::domain($second) ? 'the same' : 'different';

        return new Response(200, "$first->name and $second->name: $same email domains");
    }

    #[NoThrow]
    private static function domain(User $user): string
    {
        return explode('@', $user->email, 2)[1] ?? '';
    }
}
