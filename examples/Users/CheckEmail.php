<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

final class CheckEmail
{
    public function __invoke(Request $request): string|InvalidField
    {
        $email = $request->body['email'] ?? '';

        return str_contains($email, '@') ? $email : new InvalidField('email', 'an email address, with an @');
    }
}
