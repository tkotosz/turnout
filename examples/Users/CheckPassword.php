<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\NoThrow;

final class CheckPassword
{
    #[NoThrow]
    public function __invoke(Request $request): string|Problem
    {
        $password = $request->body['password'] ?? '';

        return strlen($password) >= 8 ? $password : new Problem('at least 8 characters');
    }
}
