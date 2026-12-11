<?php

declare(strict_types=1);

namespace Example\Infrastructure;

use Example\Domain\ApiTokens;

/** API tokens kept in memory as hashes, never as given; a token is compared in constant time. */
final readonly class InMemoryApiTokens implements ApiTokens
{
    /** @param array<string, string> $users the user of each token's hash (sha256) */
    private function __construct(private array $users)
    {
    }

    /** @param array<string, string> $tokens the user of each token, as given out */
    public static function of(array $tokens): self
    {
        $users = [];
        foreach ($tokens as $token => $user) {
            $users[hash('sha256', (string) $token)] = $user;
        }

        return new self($users);
    }

    public function userOf(string $token): ?string
    {
        $hash = hash('sha256', $token);
        foreach ($this->users as $kept => $user) {
            if (hash_equals($kept, $hash)) {
                return $user;
            }
        }

        return null;
    }
}
