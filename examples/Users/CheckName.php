<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\NoThrow;

final class CheckName
{
    #[NoThrow]
    public function __invoke(Request $request): string|InvalidField
    {
        $name = $request->body['name'] ?? '';

        return strlen($name) >= 2 ? $name : new InvalidField('name', 'at least 2 characters');
    }
}
