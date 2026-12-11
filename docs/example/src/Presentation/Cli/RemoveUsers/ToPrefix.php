<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\RemoveUsers;

use Example\Application\RemoveUsers\Data\Prefix;
use Tkotosz\NoThrow\NoThrow;

/** What was typed made the use case's input. */
final readonly class ToPrefix
{
    #[NoThrow]
    public function __invoke(RemoveUsersInput $input): Prefix
    {
        return new Prefix($input->prefix);
    }
}
