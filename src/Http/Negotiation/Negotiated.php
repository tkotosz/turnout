<?php

declare(strict_types=1);

namespace Turnout\Http\Negotiation;

use Tkotosz\NoThrow\NoThrow;

/**
 * What came in, and the media type to answer in: what `Negotiate` gives on. The step answering
 * makes the response of that type.
 *
 * @template-covariant T
 */
final readonly class Negotiated
{
    /** @param T $value */
    #[NoThrow]
    public function __construct(public mixed $value, public string $type)
    {
    }
}
