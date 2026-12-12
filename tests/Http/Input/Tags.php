<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Input;

use CuyZ\Valinor\Mapper\Http\FromBody;

/** A list read from the body's field `tags` (not the whole body): the body is an object. */
final readonly class Tags
{
    /** @param list<string> $tags */
    public function __construct(#[FromBody] public array $tags)
    {
    }
}
