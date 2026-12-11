<?php

declare(strict_types=1);

namespace Example\Presentation\Http\RemoveUsers;

use Example\Application\RemoveUsers\Data\Prefix;
use Tkotosz\NoThrow\NoThrow;

/** The request made the use case's input (its confirmation answers the question: ConfirmFromRequest). */
final readonly class ToPrefix
{
    #[NoThrow]
    public function __invoke(RemoveRequest $request): Prefix
    {
        return new Prefix($request->prefix);
    }
}
