<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

final class ParseUser
{
    public function __invoke(Request $request): User|InvalidRequest
    {
        $name = $request->body['name'] ?? '';
        $email = $request->body['email'] ?? '';
        if ($name === '' || !str_contains($email, '@')) {
            return new InvalidRequest('a user needs a name and an email');
        }

        return new User($name, $email);
    }
}
