<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\NoThrow;

/** The password typed again, the same. */
final class CheckConfirmation
{
    #[NoThrow]
    public function __invoke(Request $request): string|InvalidField
    {
        $confirmation = $request->body['confirm'] ?? '';

        return $confirmation === ($request->body['password'] ?? '') ? $confirmation : new InvalidField('confirm', 'the same password, typed again');
    }
}
