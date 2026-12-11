<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Auth;

use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Auth\Credentials;
use Turnout\Http\Auth\Unauthenticated;
use Turnout\Http\Routing\Matched;

/** The application's step: the member a bearer token is of (the tokens given in config/services.php). */
final readonly class MemberByToken
{
    /** @param array<string, Member> $tokens */
    public function __construct(private array $tokens)
    {
    }

    /**
     * @param Matched<array{id: int}> $matched
     * @return Authenticated<Member, array{id: int}>|Unauthenticated
     */
    public function __invoke(Matched $matched): Authenticated|Unauthenticated
    {
        $token = Credentials::bearer($matched->request);
        $member = $token === null ? null : $this->tokens[$token] ?? null;
        if ($member === null) {
            return new Unauthenticated($token === null ? 'Send a bearer token.' : 'The token is not valid.');
        }

        return Authenticated::as($member, $matched);
    }
}
