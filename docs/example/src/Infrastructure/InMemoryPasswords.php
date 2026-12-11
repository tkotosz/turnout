<?php

declare(strict_types=1);

namespace Example\Infrastructure;

use Example\Domain\Passwords;

/** Passwords kept in memory as hashes (password_hash), checked with password_verify. */
final readonly class InMemoryPasswords implements Passwords
{
    /** @param array<string, string> $hashes each user's password hash, by name */
    private function __construct(private array $hashes)
    {
    }

    /** @param array<string, string> $passwords each user's password, by name */
    public static function of(array $passwords): self
    {
        return new self(array_map(
            static fn (string $password): string => password_hash($password, PASSWORD_DEFAULT),
            $passwords,
        ));
    }

    public function matches(string $name, string $password): bool
    {
        return isset($this->hashes[$name]) && password_verify($password, $this->hashes[$name]);
    }
}
