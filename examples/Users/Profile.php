<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** A user's profile: the user, among all of them. */
final class Profile
{
    /** @param list<User> $all */
    #[NoThrow]
    public function __invoke(User $user, array $all): Response
    {
        return new Response(200, "$user->name <$user->email>, one of " . count($all) . ' users');
    }
}
