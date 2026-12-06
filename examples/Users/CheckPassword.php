<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

final class CheckPassword
{
    #[NoThrow]
    public function __invoke(Request $request): string|InvalidField
    {
        $password = $request->body['password'] ?? '';

        return strlen($password) >= 8 ? $password : new InvalidField('password', 'at least 8 characters');
    }
}
