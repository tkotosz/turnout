<?php

declare(strict_types=1);

namespace Example\Application\RemoveUsers\Data;

use Tkotosz\NoThrow\NoThrow;

/** The start of the names of the users to remove (never empty: that would be everyone). */
final readonly class Prefix
{
    /** @param non-empty-string $prefix */
    #[NoThrow]
    public function __construct(public string $prefix)
    {
    }
}
