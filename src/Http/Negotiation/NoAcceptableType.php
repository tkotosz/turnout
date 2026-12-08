<?php

declare(strict_types=1);

namespace Turnout\Http\Negotiation;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A request taking none of the media types the application can answer in. Answered with 406 (`NotAcceptable`). */
final readonly class NoAcceptableType implements DomainError
{
    /** @param list<string> $available what the application could have answered in */
    #[NoThrow]
    public function __construct(public array $available)
    {
    }
}
