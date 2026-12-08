<?php

declare(strict_types=1);

namespace Turnout\Http\Input;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/**
 * A request whose body cannot be read: not JSON when it says it is, a JSON value that is not an
 * object (or a list, where one is read), a type of body not read here. Answered with 400
 * (`BadRequest`).
 */
final readonly class UnreadableBody implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason)
    {
    }
}
