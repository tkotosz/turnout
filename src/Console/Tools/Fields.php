<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

/**
 * Typed reads of a document's fields (`turnout.pipeline/1`, `turnout.trace/1`, decoded as arrays):
 * a field missing or of another type reads as empty, so a document written by another version
 * is shown as far as it can be, never refused.
 */
final class Fields
{
    private function __construct()
    {
    }

    /** @param array<mixed> $data */
    public static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return is_string($value) ? $value : '';
    }

    /** @param array<mixed> $data */
    public static function line(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    /** @param array<mixed> $data */
    public static function number(array $data, string $key): float
    {
        $value = $data[$key] ?? null;

        return is_int($value) || is_float($value) ? $value : 0.0;
    }

    /**
     * @param array<mixed> $data
     * @param bool $missing what a field that is not there, or not a boolean, reads as
     */
    public static function flag(array $data, string $key, bool $missing = false): bool
    {
        $value = $data[$key] ?? null;

        return is_bool($value) ? $value : $missing;
    }

    /**
     * @param array<mixed> $data
     * @return list<string>
     */
    public static function strings(array $data, string $key): array
    {
        $values = $data[$key] ?? null;

        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>|null
     */
    public static function map(array $data, string $key): ?array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? $value : null;
    }

    /**
     * @param array<mixed> $data
     * @return list<array<mixed>>
     */
    public static function maps(array $data, string $key): array
    {
        $values = $data[$key] ?? null;

        return is_array($values) ? array_values(array_filter($values, is_array(...))) : [];
    }
}
