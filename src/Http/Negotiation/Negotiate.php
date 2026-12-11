<?php

declare(strict_types=1);

namespace Turnout\Http\Negotiation;

use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Routing\Matched;

/**
 * A step choosing the media type to answer in, from the request's `Accept` (see `Accept`): what
 * came in, with the type (`Negotiated`), or `NoAcceptableType` (406) when the client takes none.
 *
 *     ->pipe(Route::get('/users'))
 *     ->pipe(Negotiate::from(['application/json', 'text/csv']))   // Negotiated<Matched<…>>
 */
final readonly class Negotiate
{
    /** @param non-empty-list<string> $available */
    private function __construct(private array $available)
    {
    }

    /**
     * The types the application can answer in, the one it prefers first.
     *
     * @param non-empty-list<string> $available
     */
    public static function from(array $available): self
    {
        return new self($available);
    }

    /**
     * @template T of (
     *     Matched<array<string, string|int>>
     *     |Authenticated<mixed, array<string, string|int>>
     *     |ServerRequestInterface
     * )
     * @param T $in
     * @return Negotiated<T>|NoAcceptableType
     */
    public function __invoke(Matched|Authenticated|ServerRequestInterface $in): Negotiated|NoAcceptableType
    {
        $type = Accept::of(self::request($in)->getHeaderLine('Accept'))->best($this->available);

        return $type === null ? new NoAcceptableType($this->available) : new Negotiated($in, $type);
    }

    /**
     * @param (
     *     Matched<array<string, string|int>>
     *     |Authenticated<mixed, array<string, string|int>>
     *     |ServerRequestInterface
     * ) $in
     */
    private static function request(Matched|Authenticated|ServerRequestInterface $in): ServerRequestInterface
    {
        return $in instanceof ServerRequestInterface ? $in : $in->request;
    }

    /** its title, for people reading the flow: `Negotiate application/json, text/csv` */
    public function __toString(): string
    {
        return 'Negotiate ' . implode(', ', $this->available);
    }
}
