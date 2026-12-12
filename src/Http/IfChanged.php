<?php

declare(strict_types=1);

namespace Turnout\Http;

use Closure;
use Turnout\Http\Routing\Matched;

/**
 * Answering 304 before the work: a step right after a route, given the current version of what
 * the request asks for (something cheap that changes whenever the answer would: a row's
 * `updated_at`). When the request's `If-None-Match` names that version's `ETag`, it gives
 * `Unchanged` (answered 304 by `AnswerUnchanged`); otherwise the request goes on as it came. No
 * version (nothing found): it goes on too, for the route to answer as it would. The full answer
 * gives the same `ETag` with `Respond::cached(..., version: $version)`.
 *
 *     ->pipe(Route::get('/notes/{id:int}'))
 *     ->pipe(IfChanged::by(static fn (Matched $m): ?string => $versions[$m->params['id']] ?? null))
 *
 * A version read with what the container makes (a repository) is a step of the application's own
 * calling `IfChanged::check($matched, $this->orders->versionOf($matched->params['id']))`.
 */
final readonly class IfChanged
{
    /** @param Closure(Matched<array<string, string|int>>): ?string $version */
    private function __construct(private Closure $version)
    {
    }

    /** @param callable(Matched<array<string, string|int>>): ?string $version the current version of what a request asks for */
    public static function by(callable $version): self
    {
        return new self(Closure::fromCallable($version));
    }

    /**
     * @template TParams of array<string, string|int>
     * @param Matched<TParams> $matched
     * @return Matched<TParams>|Unchanged
     */
    public function __invoke(Matched $matched): Matched|Unchanged
    {
        return self::check($matched, ($this->version)($matched));
    }

    /**
     * The request on, or `Unchanged` when the client has this version.
     *
     * @template TParams of array<string, string|int>
     * @param Matched<TParams> $matched
     * @return Matched<TParams>|Unchanged
     */
    public static function check(Matched $matched, ?string $version): Matched|Unchanged
    {
        if ($version === null) {
            return $matched;
        }
        $etag = Respond::etag($version);

        return new NotModified()->has($matched->request, $etag) ? new Unchanged($etag) : $matched;
    }

    /** its title, for people reading the flow */
    public function __toString(): string
    {
        return 'If changed';
    }
}
