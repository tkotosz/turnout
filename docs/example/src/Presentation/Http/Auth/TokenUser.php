<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Auth;

use Example\Domain\ApiTokens;
use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Auth\Credentials;
use Turnout\Http\Auth\Unauthenticated;
use Turnout\Http\Routing\Matched;

/** The application's authenticating step: the user a bearer token is of, or 401. */
final readonly class TokenUser
{
    public function __construct(private ApiTokens $tokens)
    {
    }

    /**
     * @param Matched<array{id: int}> $matched
     * @return Authenticated<string, array{id: int}>|Unauthenticated
     */
    public function __invoke(Matched $matched): Authenticated|Unauthenticated
    {
        $token = Credentials::bearer($matched->request);
        if ($token === null) {
            return new Unauthenticated('Send a bearer token.');
        }
        $user = $this->tokens->userOf($token);

        return $user === null ? new Unauthenticated('The token is not valid.') : Authenticated::as($user, $matched);
    }
}
