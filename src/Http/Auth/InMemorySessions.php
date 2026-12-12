<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use Closure;
use RuntimeException;

/**
 * Sessions kept in this object: for tests, and a process serving many requests. Each lasts the
 * lifetime given (14 days by default), counted by the clock given (`time()` by default).
 */
final class InMemorySessions implements Sessions
{
    /** @var array<string, Session> by id */
    private array $sessions = [];

    /** @var Closure(): int */
    private readonly Closure $now;

    /**
     * @param positive-int $lifetime seconds
     * @param (Closure(): int)|null $now the time, in Unix seconds
     */
    public function __construct(private readonly int $lifetime = 1_209_600, ?Closure $now = null)
    {
        $this->now = $now ?? time(...);
    }

    /** @throws RuntimeException no randomness to make an id from */
    public function start(string $user): Session
    {
        $session = new Session(SessionId::make(), $user, ($this->now)() + $this->lifetime);
        $this->sessions[$session->id] = $session;

        return $session;
    }

    public function find(string $id): ?Session
    {
        $session = $this->sessions[$id] ?? null;
        if ($session !== null && $session->expires <= ($this->now)()) {
            unset($this->sessions[$id]);

            return null;
        }

        return $session;
    }

    public function end(string $id): void
    {
        unset($this->sessions[$id]);
    }
}
