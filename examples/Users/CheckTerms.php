<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\NoThrow;

final class CheckTerms
{
    #[NoThrow]
    public function __invoke(Request $request): bool|InvalidField
    {
        return ($request->body['terms'] ?? '') === 'yes' ? true : new InvalidField('terms', 'accepted');
    }
}
