<?php

declare(strict_types=1);

namespace Turnout\Http;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/**
 * The client has this version of what it asks for (`IfChanged`): answered 304, with no body
 * (`AnswerUnchanged`), before the work of the full answer is done.
 */
final readonly class Unchanged implements DomainError
{
    /** @param string $etag the `ETag` of the version the client has */
    #[NoThrow]
    public function __construct(public string $etag)
    {
    }
}
