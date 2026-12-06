<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

final class CheckName
{
    #[NoThrow]
    public function __invoke(Request $request): string|InvalidField
    {
        $name = $request->body['name'] ?? '';

        return strlen($name) >= 2 ? $name : new InvalidField('name', 'at least 2 characters');
    }
}
