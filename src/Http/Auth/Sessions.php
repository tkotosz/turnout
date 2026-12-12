<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use RuntimeException;

/**
 * Where sessions are kept: one started when a user signs in, found by its id while it lasts, ended
 * when they sign out. `InMemorySessions` (tests, one process) and `FileSessions` are here; a
 * database's is the application's own.
 */
interface Sessions
{
    /**
     * A new session for the user (by their id), with an id no one can guess.
     *
     * @throws RuntimeException the session cannot be kept
     */
    public function start(string $user): Session;

    /**
     * The session of this id, while it lasts; null for none, or one that ended.
     *
     * @throws RuntimeException the sessions cannot be read
     */
    public function find(string $id): ?Session;

    /**
     * The session ends (one already ended, or none of this id: nothing happens).
     *
     * @throws RuntimeException the session cannot be removed
     */
    public function end(string $id): void;
}
