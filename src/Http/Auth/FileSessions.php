<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use Closure;
use JsonException;
use RuntimeException;

/**
 * Sessions kept as files in a folder (made when needed): one JSON file per session, named by a
 * hash of its id, so the folder's listing gives no id away. Each lasts the lifetime given (14 days
 * by default). A session found ended is removed; one never looked for again stays until
 * `prune()` is called (a scheduled job's work).
 */
final readonly class FileSessions implements Sessions
{
    /** @var Closure(): int */
    private Closure $now;

    /**
     * @param positive-int $lifetime seconds
     * @param (Closure(): int)|null $now the time, in Unix seconds
     */
    public function __construct(private string $folder, private int $lifetime = 1_209_600, ?Closure $now = null)
    {
        $this->now = $now ?? time(...);
    }

    public function start(string $user): Session
    {
        $session = new Session(SessionId::make(), $user, ($this->now)() + $this->lifetime);
        if (!is_dir($this->folder) && !@mkdir($this->folder, 0o700, true) && !is_dir($this->folder)) {
            throw new RuntimeException("The sessions' folder cannot be made: {$this->folder}");
        }
        try {
            $json = json_encode(['user' => $session->user, 'expires' => $session->expires], JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('A user id that has no JSON form: ' . $e->getMessage(), previous: $e);
        }
        if (@file_put_contents($this->file($session->id), $json, LOCK_EX) === false) {
            throw new RuntimeException("A session cannot be written in {$this->folder}");
        }

        return $session;
    }

    public function find(string $id): ?Session
    {
        $file = $this->file($id);
        if (!is_file($file)) {
            return null;
        }
        $json = @file_get_contents($file);
        if ($json === false) {
            throw new RuntimeException("A session cannot be read in {$this->folder}");
        }
        $data = json_decode($json, true);
        if (!is_array($data) || !is_string($data['user'] ?? null) || !is_int($data['expires'] ?? null)) {
            return null;
        }
        if ($data['expires'] <= ($this->now)()) {
            @unlink($file);

            return null;
        }

        return new Session($id, $data['user'], $data['expires']);
    }

    public function end(string $id): void
    {
        $file = $this->file($id);
        if (is_file($file) && !@unlink($file)) {
            throw new RuntimeException("A session cannot be removed in {$this->folder}");
        }
    }

    /**
     * Removes every session that has ended; how many.
     *
     * @throws RuntimeException a file cannot be removed
     */
    public function prune(): int
    {
        $removed = 0;
        foreach (glob($this->folder . '/*.json') ?: [] as $file) {
            $data = json_decode((string) @file_get_contents($file), true);
            $expires = is_array($data) && is_int($data['expires'] ?? null) ? $data['expires'] : 0;
            if ($expires <= ($this->now)()) {
                if (!@unlink($file)) {
                    throw new RuntimeException("A session cannot be removed in {$this->folder}");
                }
                $removed++;
            }
        }

        return $removed;
    }

    private function file(string $id): string
    {
        return $this->folder . '/' . hash('sha256', $id) . '.json';
    }
}
