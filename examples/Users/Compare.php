<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** Two users side by side. */
final class Compare
{
    /** @param array{first: User, second: User} $users */
    #[NoThrow]
    public function __invoke(array $users): Response
    {
        ['first' => $first, 'second' => $second] = $users;
        $same = self::domain($first) === self::domain($second) ? 'the same' : 'different';

        return new Response(200, "$first->name and $second->name: $same email domains");
    }

    #[NoThrow]
    private static function domain(User $user): string
    {
        return explode('@', $user->email, 2)[1] ?? '';
    }
}
