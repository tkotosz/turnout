<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\NoThrow;

final class CheckEmail
{
    #[NoThrow]
    public function __invoke(Request $request): string|Problem
    {
        $email = $request->body['email'] ?? '';

        return str_contains($email, '@') ? $email : new Problem('an email address, with an @');
    }
}
