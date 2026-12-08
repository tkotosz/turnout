<?php

declare(strict_types=1);

namespace Turnout\Http\Input;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/**
 * A request read, but not what the class it is mapped onto takes: every problem by the path of
 * its field (`email`, `rows.2.name`; a list's row: `2`, an int key; the whole input: `*`). Answered with 422
 * (`UnprocessableInput`).
 */
final readonly class InvalidInput implements DomainError
{
    /** @param non-empty-array<array-key, string> $errors each problem, by the path of its field */
    #[NoThrow]
    public function __construct(public array $errors)
    {
    }
}
